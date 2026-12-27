<?php

/**
 * DeviceIconsTest.php
 *
 * Devices are shown with an icon of what they are (switch, router, firewall, ...), never with
 * a manufacturer's logo.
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

namespace LibreNMS\Tests\Unit\Ahuva;

use App\Models\Device;
use App\Services\Ahuva\Appearance\Icons;
use LibreNMS\Enum\DeviceType;
use LibreNMS\Tests\TestCase;

final class DeviceIconsTest extends TestCase
{
    public function testEveryDeviceTypeHasItsOwnPicture(): void
    {
        foreach (DeviceType::cases() as $type) {
            $meaning = Icons::forDevice($type->value);
            $this->assertTrue(Icons::has($meaning), $type->value);
            $this->assertFileExists(public_path("images/ahuva/devices/$meaning.svg"), $type->value);
        }
    }

    public function testRoutersSwitchesAndFirewallsAreToldApart(): void
    {
        $this->assertSame('switch', Icons::forDevice('network', 'ios'));
        $this->assertSame('router', Icons::forDevice('network', 'routeros'));
        $this->assertSame('firewall', Icons::forDevice('firewall', 'fortigate'));
        $this->assertSame('access-point', Icons::forDevice('wireless', 'unifi'));
        $this->assertSame('device', Icons::forDevice(null));
        $this->assertSame('device', Icons::forDevice('something new'));
    }

    public function testAStoredLogoNameIsIgnored(): void
    {
        $device = new Device(['os' => 'ios', 'type' => 'network', 'icon' => 'cisco.svg']);

        $this->assertSame('images/ahuva/devices/switch.svg', $device->icon);
        $this->assertStringEndsWith('/images/ahuva/devices/switch.svg', $device->logo());
        $this->assertSame('images/ahuva/devices/device.svg', (new Device)->icon);
    }

    public function testNoManufacturerLogosAreShipped(): void
    {
        $this->assertDirectoryDoesNotExist(public_path('images/os'));
        $this->assertDirectoryDoesNotExist(public_path('images/logos'));

        foreach (glob(public_path('images/ahuva/devices/*.svg')) as $file) {
            $svg = (string) file_get_contents($file);
            $this->assertTrue(Icons::has(basename($file, '.svg')), $file);
            $this->assertNotFalse(simplexml_load_string($svg), $file);
            $this->assertStringNotContainsString('href', $svg, $file);
        }
    }
}
