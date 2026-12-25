<?php

declare(strict_types=1);

/**
 * WhatsappTest.php
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 * @copyright  2026 Ahuva Enosh Varma
 */

namespace LibreNMS\Tests\Unit\Alert\Transports;

use App\Models\AlertTransport;
use App\Models\Device;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LibreNMS\Alert\AlertData;
use LibreNMS\Alert\Transport;
use LibreNMS\Exceptions\AlertTransportDeliveryException;
use LibreNMS\Tests\TestCase;

final class WhatsappTest extends TestCase
{
    private function transport(array $config): Transport\Whatsapp
    {
        return new Transport\Whatsapp(new AlertTransport([
            'transport_config' => $config + [
                'whatsapp-phone-id' => '123456789012345',
                'whatsapp-token' => 'secret-token',
                'whatsapp-to' => '+91 98765 43210, +971 50 123 4567',
            ],
        ]));
    }

    private function alert(): array
    {
        /** @var Device $device */
        $device = Device::factory()->make(['hostname' => 'core-sw.example.net']);

        return AlertData::testData($device);
    }

    public function testTextMessageToEveryRecipient(): void
    {
        Http::fake();

        $this->assertTrue($this->transport([])->deliverAlert($this->alert()));

        Http::assertSentCount(2);
        $sentTo = [];
        Http::assertSent(function (Request $request) use (&$sentTo): bool {
            $this->assertSame('https://graph.facebook.com/v21.0/123456789012345/messages', $request->url());
            $this->assertSame('POST', $request->method());
            $this->assertSame('Bearer secret-token', $request->header('Authorization')[0]);
            $this->assertSame('whatsapp', $request['messaging_product']);
            $this->assertSame('text', $request['type']);
            $this->assertStringContainsString('Testing transport from Ahuva NMS', $request['text']['body']);
            $this->assertFalse($request['text']['preview_url']);
            $sentTo[] = $request['to'];

            return true;
        });
        $this->assertSame(['919876543210', '971501234567'], $sentTo);
    }

    public function testTemplateMessage(): void
    {
        Http::fake();

        $this->transport([
            'whatsapp-template' => 'network_alert',
            'whatsapp-language' => 'en',
            'whatsapp-to' => '+919876543210',
            'whatsapp-api-version' => 'v22.0',
        ])->deliverAlert($this->alert());

        Http::assertSent(function (Request $request): bool {
            $this->assertSame('https://graph.facebook.com/v22.0/123456789012345/messages', $request->url());
            $this->assertSame('template', $request['type']);
            $this->assertSame('network_alert', $request['template']['name']);
            $this->assertSame('en', $request['template']['language']['code']);
            $text = $request['template']['components'][0]['parameters'][0]['text'];
            $this->assertStringNotContainsString("\n", $text, 'template parameters may not contain new lines');
            $this->assertStringContainsString('Testing transport from Ahuva NMS', $text);

            return true;
        });
    }

    public function testFailureIsReported(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid OAuth access token']], 401)]);

        $this->expectException(AlertTransportDeliveryException::class);
        $this->transport([])->deliverAlert($this->alert());
    }

    public function testRecipientParsing(): void
    {
        $this->assertSame(['919876543210'], Transport\Whatsapp::recipients('+91 9876543210'));
        $this->assertSame(['919876543210', '14155550123'], Transport\Whatsapp::recipients("+91-98765-43210;\n+1 (415) 555-0123, +91 98765 43210"));
        $this->assertSame([], Transport\Whatsapp::recipients('12, abc'));
    }

    public function testAlertTextIsPlain(): void
    {
        $this->assertSame("Port down\n\nGi1/0/1 & Gi1/0/2", Transport\Whatsapp::alertText(['title' => '<b>Port down</b>', 'msg' => 'Gi1/0/1 &amp; Gi1/0/2']));
        $this->assertSame('Only title', Transport\Whatsapp::alertText(['title' => 'Only title', 'msg' => 'Only title']));
    }
}
