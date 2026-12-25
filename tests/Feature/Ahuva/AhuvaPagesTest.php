<?php

/**
 * AhuvaPagesTest.php
 *
 * The Live Topology, Discovery, End Devices and Network Health pages:
 * who may open them and who may scan or change discovery settings.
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

namespace LibreNMS\Tests\Feature\Ahuva;

use App\Facades\LibrenmsConfig;
use App\Models\AhuvaNetworkIssue;
use App\Models\Secret;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use LibreNMS\Enum\SecretType;
use LibreNMS\Tests\DBTestCase;

final class AhuvaPagesTest extends DBTestCase
{
    use DatabaseTransactions;

    private const array PAGES = ['/ahuva/topology', '/ahuva/discovery', '/ahuva/endpoints', '/ahuva/health'];

    private function settings(array $values): array
    {
        return $values + ['exclude' => '', 'scan_interval' => 6, 'auto_add' => false, 'tcp_probes' => true, 'enabled' => true];
    }

    public function testPagesNeedALogin(): void
    {
        foreach (self::PAGES as $page) {
            $this->get($page)->assertRedirect();
        }
        $this->getJson('/ahuva/topology/data')->assertUnauthorized();
    }

    public function testAdminCanOpenEveryPage(): void
    {
        $admin = User::factory()->admin()->create(['enabled' => true]);

        foreach (self::PAGES as $page) {
            $this->actingAs($admin)->get($page)->assertOk()->assertSee('ahuva-page', false);
        }
        $this->actingAs($admin)->getJson('/ahuva/topology/data')->assertOk()->assertJsonStructure(['nodes', 'edges', 'meta']);
        $this->actingAs($admin)->getJson('/ahuva/health/data')->assertOk();
        $this->actingAs($admin)->getJson('/ahuva/endpoints/data')->assertOk();
    }

    public function testDiscoveryLinksToSnmpCredentialsUntilOneIsSaved(): void
    {
        $admin = User::factory()->admin()->create(['enabled' => true]);
        $link = route('settings', ['tab' => 'poller', 'section' => 'snmp']);

        // the page also carries its texts for the scripts, so look for the warning itself
        LibrenmsConfig::set('snmp.default_credentials', []);
        $this->actingAs($admin)->get('/ahuva/discovery')->assertOk()
            ->assertSee('id="an-no-snmp"', false)
            ->assertSee('href="' . $link . '"', false);

        $secret = Secret::factory()->create(['secret_type' => SecretType::SnmpCommunity, 'data' => ['community' => 'ahuva-test']]);
        LibrenmsConfig::set('snmp.default_credentials', [$secret->id]);
        $this->actingAs($admin)->get('/ahuva/discovery')->assertOk()
            ->assertDontSee('id="an-no-snmp"', false)
            ->assertDontSee('href="' . $link . '"', false);
    }

    public function testHealthSummaryCountsEveryKindOfProblem(): void
    {
        $admin = User::factory()->admin()->create(['enabled' => true]);
        $types = [
            'loop_self' => 'critical', 'loop_redundant' => 'critical', 'mac_flap' => 'critical', 'syslog_loop' => 'critical',
            'broadcast_storm' => 'critical', 'stp_changes' => 'warning', 'stp_root_change' => 'warning', 'unmanaged_switch' => 'info',
        ];
        foreach ($types as $type => $severity) {
            AhuvaNetworkIssue::create(['fingerprint' => "test:$type", 'type' => $type, 'severity' => $severity, 'title' => "test $type", 'first_seen' => now(), 'last_seen' => now()]);
        }
        AhuvaNetworkIssue::create(['fingerprint' => 'test:old', 'type' => 'syslog_loop', 'severity' => 'critical', 'title' => 'resolved', 'first_seen' => now(), 'last_seen' => now(), 'resolved_at' => now()]);

        $this->actingAs($admin)->getJson('/ahuva/health/data')->assertOk()
            ->assertJsonPath('summary.loops', 4)
            ->assertJsonPath('summary.storms', 1)
            ->assertJsonPath('summary.stp', 2)
            ->assertJsonPath('summary.critical', 5)
            ->assertJsonPath('summary.warning', 2)
            ->assertJsonPath('summary.info', 1)
            ->assertJsonCount(8, 'active');
    }

    public function testReadOnlyUserCannotScanOrChangeSettings(): void
    {
        $user = User::factory()->read()->create(['enabled' => true]);

        $this->actingAs($user)->get('/ahuva/discovery')->assertForbidden();
        $this->actingAs($user)->postJson('/ahuva/discovery/scan')->assertForbidden();
        $this->actingAs($user)->postJson('/ahuva/discovery/settings', $this->settings(['networks' => '192.168.1.0/24']))->assertForbidden();
        $this->actingAs($user)->postJson('/ahuva/health/check')->assertForbidden();
    }

    public function testDiscoverySettingsAreValidated(): void
    {
        $admin = User::factory()->admin()->create(['enabled' => true]);

        $this->actingAs($admin)->postJson('/ahuva/discovery/settings', $this->settings(['networks' => '10.0.0.0/8']))
            ->assertUnprocessable()->assertJsonValidationErrors('networks');
        $this->actingAs($admin)->postJson('/ahuva/discovery/settings', $this->settings(['networks' => 'not-a-network']))
            ->assertUnprocessable()->assertJsonValidationErrors('networks');

        $this->actingAs($admin)->postJson('/ahuva/discovery/settings', $this->settings(['networks' => "192.168.1.0/24\n10.20.0.0/22", 'exclude' => '192.168.1.0/30']))
            ->assertOk()->assertJson(['networks' => ['192.168.1.0/24', '10.20.0.0/22'], 'exclude' => ['192.168.1.0/30']]);
        $this->assertSame(['192.168.1.0/24', '10.20.0.0/22'], LibrenmsConfig::get('ahuva.discovery.networks'));
    }
}
