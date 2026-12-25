<?php

/**
 * NetworkHealthTest.php
 *
 * Loop, storm and MAC flap detection on real database rows, the issue
 * life cycle, and the alert rule templates that send them as alerts.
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

use App\Models\AhuvaNetworkIssue;
use App\Models\Device;
use App\Models\Link;
use App\Models\Port;
use App\Models\PortsFdb;
use App\Models\PortStatistic;
use App\Services\Ahuva\Health\Issue;
use App\Services\Ahuva\Health\IssueRecorder;
use App\Services\Ahuva\Health\NetworkHealthMonitor;
use App\Services\Ahuva\Names;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use LibreNMS\Alerting\QueryBuilderParser;
use LibreNMS\Tests\DBTestCase;

final class NetworkHealthTest extends DBTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Names::flush();
    }

    private function switch(string $name): Device
    {
        return Device::factory()->create([
            'hostname' => $name . '.example.net',
            'sysName' => $name,
            'display' => null,
            'status' => 1,
            'disabled' => 0,
            'ignore' => 0,
            'type' => 'network',
        ]);
    }

    private function port(Device $device, string $name): Port
    {
        return Port::factory()->create([
            'device_id' => $device->device_id,
            'ifName' => $name,
            'ifDescr' => $name,
            'ifOperStatus' => 'up',
            'ifAdminStatus' => 'up',
            'deleted' => 0,
            'disabled' => 0,
            'ignore' => 0,
            'poll_time' => time(),
        ]);
    }

    public function testCableBetweenTwoPortsOfOneSwitchIsALoop(): void
    {
        $switch = $this->switch('acc-sw2');
        $port6 = $this->port($switch, 'Eth1/6');
        $port7 = $this->port($switch, 'Eth1/7');
        // both ends of the cable show up in LLDP
        foreach ([[$port6, $port7], [$port7, $port6]] as [$local, $remote]) {
            Link::factory()->create([
                'local_device_id' => $switch->device_id,
                'local_port_id' => $local->port_id,
                'remote_device_id' => $switch->device_id,
                'remote_port_id' => $remote->port_id,
                'remote_port' => $remote->ifName,
                'active' => 1,
            ]);
        }

        $issues = app(NetworkHealthMonitor::class)->selfLoops();

        $this->assertCount(1, $issues);
        $this->assertSame('loop_self', $issues[0]->type);
        $this->assertSame('critical', $issues[0]->severity);
        $this->assertSame('Loop: port Eth1/6 is cabled to port Eth1/7 on the same switch acc-sw2', $issues[0]->title);
        $this->assertSame($switch->device_id, $issues[0]->deviceId);
    }

    public function testBroadcastStormOnOnePort(): void
    {
        $switch = $this->switch('acc-sw2');
        $stormy = $this->port($switch, 'Eth1/5');
        $quiet = $this->port($switch, 'Eth1/1');
        PortStatistic::factory()->create(['port_id' => $stormy->port_id, 'ifInBroadcastPkts_rate' => 350000, 'ifInMulticastPkts_rate' => 10]);
        PortStatistic::factory()->create(['port_id' => $quiet->port_id, 'ifInBroadcastPkts_rate' => 20, 'ifInMulticastPkts_rate' => 5]);

        $issues = app(NetworkHealthMonitor::class)->storms();

        $this->assertCount(1, $issues);
        $this->assertSame('broadcast_storm', $issues[0]->type);
        $this->assertSame('critical', $issues[0]->severity, 'far above the 1000 packets/s threshold');
        $this->assertSame($stormy->port_id, $issues[0]->portId);
        $this->assertSame('Broadcast storm on acc-sw2 port Eth1/5: 350,000 broadcast packets/s (a loop is likely)', $issues[0]->title);
    }

    public function testOneMacOnTwoAccessPortsOfOneSwitch(): void
    {
        $switch = $this->switch('acc-sw1');
        $port5 = $this->port($switch, 'Eth1/5');
        $port6 = $this->port($switch, 'Eth1/6');
        $port9 = $this->port($switch, 'Eth1/9');
        foreach ([$port5, $port6] as $port) {
            PortsFdb::factory()->create(['device_id' => $switch->device_id, 'port_id' => $port->port_id, 'mac_address' => '00e04c0a0b0c', 'vlan' => 10]);
        }
        // the same MAC in another VLAN is a different MAC table entry, not a flap
        PortsFdb::factory()->create(['device_id' => $switch->device_id, 'port_id' => $port9->port_id, 'mac_address' => '00e04c0a0b0c', 'vlan' => 20]);

        $issues = app(NetworkHealthMonitor::class)->macFlaps();

        $this->assertCount(1, $issues);
        $this->assertSame('mac_flap', $issues[0]->type);
        $this->assertSame([$port5->port_id, $port6->port_id], $issues[0]->details['ports']);
        $this->assertStringStartsWith('MAC 00:e0:4c:0a:0b:0c is on 2 access ports of acc-sw1 at once (Eth1/5, Eth1/6)', $issues[0]->title);
    }

    public function testLoopMessagesInSyslogBecomeOneIssuePerDeviceAndKind(): void
    {
        $switch = $this->switch('acc-sw1');
        $monitor = app(NetworkHealthMonitor::class);
        $this->assertSame([], $monitor->syslogLoops(), 'the first run only remembers where the log is now');

        $row = ['device_id' => $switch->device_id, 'facility' => 'local7', 'priority' => 'warning', 'level' => 'warning', 'timestamp' => now()];
        foreach ([1, 2, 3] as $n) {
            DB::table('syslog')->insert($row + ['tag' => 'SW_MATM', 'program' => '%SW_MATM-4-MACFLAP_NOTIF', 'msg' => "Host 00e0.4c0a.0b0c in vlan 10 is flapping between port Eth1/5 and port Eth1/6 ($n)"]);
        }
        DB::table('syslog')->insert($row + ['tag' => 'sshd', 'program' => 'sshd', 'msg' => 'Accepted password for admin from 192.0.2.10']);

        $issues = $monitor->syslogLoops();

        $this->assertCount(1, $issues);
        $this->assertSame('syslog_loop', $issues[0]->type);
        $this->assertSame('critical', $issues[0]->severity);
        $this->assertSame(3, $issues[0]->details['messages']);
        $this->assertStringStartsWith('acc-sw1 reports MAC address flapping: Host 00e0.4c0a.0b0c', $issues[0]->title);

        // no new messages: the issue stays open for a while instead of flapping
        $this->assertCount(1, $monitor->syslogLoops());
    }

    public function testIssuesOpenStayOpenAndResolve(): void
    {
        $switch = $this->switch('core-sw');
        $recorder = app(IssueRecorder::class);
        $issue = new Issue(type: 'loop_self', severity: 'critical', title: 'Loop: test cable', key: 'test-1', deviceId: $switch->device_id);

        $this->assertSame(1, $recorder->sync([$issue], ['loop_self']));
        $this->assertSame(0, $recorder->sync([$issue], ['loop_self']), 'still there: not new again');
        $record = AhuvaNetworkIssue::firstWhere('fingerprint', $issue->fingerprint);
        $this->assertNull($record->resolved_at);
        $this->assertDatabaseHas('eventlog', ['device_id' => $switch->device_id, 'type' => 'ahuva-loop', 'message' => 'Ahuva NMS: Loop: test cable']);

        $recorder->sync([], ['loop_self']);
        $this->assertNotNull($record->refresh()->resolved_at, 'gone: resolved');

        $this->assertSame(1, $recorder->sync([$issue], ['loop_self']), 'back again: a new occurrence');
        $this->assertNull($record->refresh()->resolved_at);
    }

    public function testEventIssuesAreResolvedStraightAway(): void
    {
        $issue = new Issue(type: 'endpoint_new', severity: 'info', title: 'New device on the network: printer on port Eth1/2', key: '001ba922c3d4');

        app(IssueRecorder::class)->sync([$issue], ['endpoint_new']);

        $this->assertNotNull(AhuvaNetworkIssue::firstWhere('fingerprint', $issue->fingerprint)->resolved_at);
    }

    public function testLoopAlertRuleTemplateFollowsTheIssue(): void
    {
        $rules = json_decode((string) file_get_contents(resource_path('definitions/alert_rules.json')), true);
        $rule = collect($rules)->firstWhere('name', 'Ahuva NMS: Network loop detected');
        $this->assertNotNull($rule);
        $sql = QueryBuilderParser::fromJson($rule['builder'])->toSql();

        $switch = $this->switch('acc-sw2');
        $recorder = app(IssueRecorder::class);
        $recorder->sync([new Issue(type: 'loop_self', severity: 'critical', title: 'Loop', key: 'alert-test', deviceId: $switch->device_id)], ['loop_self']);
        $this->assertCount(1, DB::select($sql, [$switch->device_id]), 'open loop: alert');

        AhuvaNetworkIssue::where('fingerprint', 'loop_self:alert-test')->update(['acknowledged_at' => now()]);
        $this->assertCount(0, DB::select($sql, [$switch->device_id]), 'acknowledged: no alert');

        AhuvaNetworkIssue::where('fingerprint', 'loop_self:alert-test')->update(['acknowledged_at' => null]);
        $recorder->sync([], ['loop_self']);
        $this->assertCount(0, DB::select($sql, [$switch->device_id]), 'resolved: the alert recovers');
    }
}
