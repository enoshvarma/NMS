<?php

/**
 * NetworkHealthMonitor.php
 *
 * Finds layer 2 problems before users call about them:
 *
 *  - Loop cables: LLDP/CDP shows a switch port connected to another port of
 *    the same switch.
 *  - Loop risk: two or more links between the same two switches that are all
 *    forwarding, not aggregated and not blocked by spanning tree.
 *  - Spanning tree instability: topology change counters rising fast, or a
 *    new root bridge.
 *  - Broadcast and multicast storms from the port packet rates.
 *  - MAC flapping: one MAC address on two access ports of the same switch.
 *  - Loop, BPDU guard, storm control and MAC flap messages in syslog.
 *  - Possible unmanaged switches or hubs: many devices behind one access port.
 *  - Topology changes: links lost and new neighbours.
 *
 * Every detector only reads data Ahuva NMS already collects. Nothing is ever
 * changed on a device: problems are reported (and alert rules can notify),
 * the engineer decides what to do.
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

namespace App\Services\Ahuva\Health;

use App\Services\Ahuva\AhuvaSettings;
use App\Services\Ahuva\Discovery\EndpointInventory;
use App\Services\Ahuva\Names;
use App\Services\Ahuva\StateStore;
use App\Services\Ahuva\Topology\TopologyBuilder;
use Illuminate\Support\Facades\DB;

class NetworkHealthMonitor
{
    /** Syslog patterns, checked in order: [regex, severity, short description]. */
    /** A loop reported in syslog stays open until the device has been quiet this long. */
    public const int SYSLOG_OPEN_MINUTES = 30;

    private const array SYSLOG_PATTERNS = [
        ['/macflap|mac[ _-]?flap|mac address flapping|flapping between port|is flapping between|mac[ _-]?move|host .* moved/i', 'critical', 'MAC address flapping'],
        ['/loop[ _-]?(guard|protect|detect)|loopguard|loop occurred|loop found|loop detected|loopback detected|\bldf\b/i', 'critical', 'loop detected by the switch'],
        ['/bpdu[ _-]?guard|bpduguard|err-?disable.*(bpdu|loop)|bpdu received.*(disabl|shut)/i', 'critical', 'port shut by BPDU guard'],
        ['/storm[ _-]?control|broadcast storm|multicast storm|storm detected|storm_control/i', 'warning', 'storm control triggered'],
    ];

    public function __construct(
        private readonly AhuvaSettings $settings,
        private readonly StateStore $state,
        private readonly IssueRecorder $recorder,
        private readonly EndpointInventory $inventory,
        private readonly TopologyBuilder $topology,
    ) {
    }

    /**
     * Run every detector and record what it finds.
     *
     * @param  Issue[]  $extra  issues found by other parts (new and moved end devices)
     * @return array<string, int> new issues per detector
     */
    public function run(array $extra = []): array
    {
        return [
            'loop_self' => $this->recorder->sync($this->selfLoops(), ['loop_self']),
            'loop_redundant' => $this->recorder->sync($this->redundantLinks(), ['loop_redundant']),
            'stp' => $this->recorder->sync($this->spanningTree(), ['stp_changes', 'stp_root_change']),
            'storms' => $this->recorder->sync($this->storms(), ['broadcast_storm', 'multicast_storm']),
            'mac_flap' => $this->recorder->sync($this->macFlaps(), ['mac_flap']),
            'syslog' => $this->recorder->sync($this->syslogLoops(), ['syslog_loop']),
            'unmanaged' => $this->recorder->sync($this->unmanagedSwitches(), ['unmanaged_switch']),
            'topology' => $this->recorder->sync($this->topologyChanges(), ['link_lost', 'neighbour_new']),
            'endpoints' => $this->recorder->sync($extra, ['endpoint_new', 'endpoint_moved']),
        ];
    }

    /**
     * @return Issue[]
     */
    public function selfLoops(): array
    {
        $issues = [];
        $rows = DB::table('links')
            ->where('active', 1)
            ->whereNotNull('remote_device_id')
            ->whereColumn('local_device_id', 'remote_device_id')
            ->whereColumn('local_port_id', '!=', 'remote_port_id')
            ->get(['local_device_id', 'local_port_id', 'remote_port_id', 'remote_port']);

        foreach ($rows as $row) {
            $ports = [(int) $row->local_port_id, (int) $row->remote_port_id];
            sort($ports);
            $key = $row->local_device_id . ':' . implode('-', $ports);
            if (isset($issues[$key])) {
                continue; // both ends of the cable report the same loop
            }
            $issues[$key] = new Issue(
                type: 'loop_self',
                severity: 'critical',
                title: sprintf('Loop: port %s is cabled to port %s on the same switch %s', $this->portName($ports[0]) ?: $row->remote_port, $this->portName($ports[1]) ?: $row->remote_port, $this->deviceName((int) $row->local_device_id)),
                key: $key,
                deviceId: (int) $row->local_device_id,
                portId: $ports[0] ?: null,
                remoteDeviceId: (int) $row->local_device_id,
                remotePortId: $ports[1] ?: null,
                details: ['advice' => 'Remove the cable between these two ports, or make sure spanning tree / loop protection is enabled on both.'],
            );
        }

        return array_values($issues);
    }

    /**
     * @return Issue[]
     */
    public function redundantLinks(): array
    {
        $links = DB::table('links')
            ->where('active', 1)
            ->whereNotNull('remote_device_id')
            ->where('remote_device_id', '>', 0)
            ->whereColumn('local_device_id', '!=', 'remote_device_id')
            ->get(['local_device_id', 'local_port_id', 'remote_device_id', 'remote_port_id']);

        // distinct local ports per ordered device pair
        $pairs = [];
        foreach ($links as $link) {
            $pairs[$link->local_device_id . '-' . $link->remote_device_id][(int) $link->local_port_id] = (int) $link->remote_port_id;
        }

        $issues = [];
        $reported = [];
        foreach ($pairs as $pair => $ports) {
            if (count($ports) < 2) {
                continue;
            }
            [$local, $remote] = array_map('intval', explode('-', $pair));
            $canonical = min($local, $remote) . '-' . max($local, $remote);
            if (isset($reported[$canonical])) {
                continue;
            }

            $portIds = array_keys($ports);
            $states = DB::table('ports_stp')->whereIn('port_id', array_merge($portIds, array_filter(array_values($ports))))->pluck('state')->map(fn ($s) => strtolower((string) $s))->all();
            $blocked = array_intersect($states, ['blocking', 'discarding', 'broken']) !== [];
            $aggregated = DB::table('ports_stack')->join('ports', 'ports.port_id', '=', 'ports_stack.high_port_id')
                ->whereIn('ports_stack.low_port_id', $portIds)
                ->whereIn('ports.ifType', ['ieee8023adLag', 'propMultiplexor'])
                ->distinct()->count('ports_stack.high_port_id') === 1
                && DB::table('ports_stack')->whereIn('low_port_id', $portIds)->count() >= count($portIds);
            $up = DB::table('ports')->whereIn('port_id', $portIds)->where('ifOperStatus', 'up')->count();

            if ($blocked || $aggregated || $up < 2) {
                continue;
            }

            $reported[$canonical] = true;
            $names = array_map(fn ($id) => $this->portName($id), $portIds);
            $issues[] = new Issue(
                type: 'loop_redundant',
                severity: 'warning',
                title: sprintf('Loop risk: %d links between %s and %s are all forwarding (%s) without link aggregation or a spanning tree block', count($portIds), $this->deviceName($local), $this->deviceName($remote), implode(', ', $names)),
                key: $canonical,
                deviceId: $local,
                portId: $portIds[0],
                remoteDeviceId: $remote,
                details: ['ports' => $portIds, 'stp_states' => array_values(array_unique($states)), 'advice' => 'If these links are an LACP/port-channel this is fine; otherwise configure link aggregation or make sure spanning tree blocks one of them.'],
            );
        }

        return $issues;
    }

    /**
     * @return Issue[]
     */
    public function spanningTree(): array
    {
        $previous = (array) $this->state->get('stp', []);
        $current = [];
        $issues = [];
        $threshold = $this->settings->stpChangeThreshold();
        $now = time();

        foreach (DB::table('stp')->get(['stp_id', 'device_id', 'vlan', 'topChanges', 'designatedRoot']) as $row) {
            $id = (string) $row->stp_id;
            $changes = (int) $row->topChanges;
            $root = strtolower((string) $row->designatedRoot);
            $current[$id] = ['changes' => $changes, 'root' => $root, 'at' => $now];
            $before = $previous[$id] ?? null;
            if ($before === null) {
                continue;
            }

            $elapsed = max(60, $now - (int) $before['at']);
            $delta = $changes - (int) $before['changes'];
            if ($delta > 0) {
                // normalise to changes per 5 minutes, so a slow refresh does not hide a storm
                $rate = $delta * 300 / $elapsed;
                if ($rate >= $threshold) {
                    $issues[] = new Issue(
                        type: 'stp_changes',
                        severity: $rate >= $threshold * 3 ? 'critical' : 'warning',
                        title: sprintf('Spanning tree on %s%s changed %d times in %s: a loop or a flapping link is likely', $this->deviceName((int) $row->device_id), $row->vlan ? " (VLAN $row->vlan)" : '', $delta, trans_choice(':count minute|:count minutes', max(1, (int) round($elapsed / 60)))),
                        key: $id,
                        deviceId: (int) $row->device_id,
                        details: ['changes' => $delta, 'minutes' => round($elapsed / 60, 1), 'advice' => 'Look for a port that keeps going up and down, a new cable creating a loop, or a device sending BPDUs.'],
                    );
                }
            }

            $previousRoot = (string) ($before['root'] ?? '');
            if ($previousRoot !== '' && $root !== '' && $root !== $previousRoot && $root !== '0' && $previousRoot !== '0') {
                $issues[] = new Issue(
                    type: 'stp_root_change',
                    severity: 'warning',
                    title: sprintf('New spanning tree root seen by %s%s: %s (was %s)', $this->deviceName((int) $row->device_id), $row->vlan ? " (VLAN $row->vlan)" : '', $root, $previousRoot),
                    key: $id . ':' . $root,
                    deviceId: (int) $row->device_id,
                    details: ['root' => $root, 'previous_root' => $previousRoot, 'advice' => 'An unexpected root bridge can mean a new switch was plugged in with a better priority. Set root priorities on your core switches.'],
                );
            }
        }

        // keep the readings of rows we could not compare yet, so a missed run does not reset them
        $this->state->put('stp', $current + array_intersect_key($previous, $current));

        return $issues;
    }

    /**
     * @return Issue[]
     */
    public function storms(): array
    {
        $broadcast = $this->settings->broadcastPps();
        $multicast = $this->settings->multicastPps();

        $rows = DB::table('ports_statistics')
            ->join('ports', 'ports.port_id', '=', 'ports_statistics.port_id')
            ->join('devices', 'devices.device_id', '=', 'ports.device_id')
            ->where('devices.status', 1)
            ->where('devices.disabled', 0)
            ->where('ports.deleted', 0)
            ->where('ports.disabled', 0)
            ->where('ports.ignore', 0)
            ->where('ports.ifOperStatus', 'up')
            ->where('ports.poll_time', '>', time() - 1200)
            ->where(fn ($q) => $q->where('ports_statistics.ifInBroadcastPkts_rate', '>=', $broadcast)->orWhere('ports_statistics.ifInMulticastPkts_rate', '>=', $multicast))
            ->get(['ports.port_id', 'ports.device_id', 'ports_statistics.ifInBroadcastPkts_rate as bcast', 'ports_statistics.ifInMulticastPkts_rate as mcast']);

        $perDevice = $rows->countBy('device_id');
        $issues = [];
        foreach ($rows as $row) {
            foreach ([['broadcast_storm', 'broadcast', (float) $row->bcast, $broadcast], ['multicast_storm', 'multicast', (float) $row->mcast, $multicast]] as [$type, $what, $rate, $limit]) {
                if ($rate < $limit) {
                    continue;
                }
                $severe = $rate >= $limit * 10 || ($perDevice[$row->device_id] ?? 0) >= 3;
                $issues[] = new Issue(
                    type: $type,
                    severity: $severe ? 'critical' : 'warning',
                    title: sprintf('%s storm on %s port %s: %s %s packets/s%s', ucfirst($what), $this->deviceName((int) $row->device_id), $this->portName((int) $row->port_id), number_format($rate), $what, $severe ? ' (a loop is likely)' : ''),
                    key: (string) $row->port_id,
                    deviceId: (int) $row->device_id,
                    portId: (int) $row->port_id,
                    details: ['pps' => round($rate), 'threshold' => $limit, 'ports_on_device' => $perDevice[$row->device_id] ?? 1, 'advice' => 'Check for a loop on or behind this port. Storm control on access ports limits the damage.'],
                );
            }
        }

        return $issues;
    }

    /**
     * One MAC address on two or more access ports of the same switch at the same time.
     *
     * @return Issue[]
     */
    public function macFlaps(): array
    {
        $uplinks = $this->inventory->uplinkPorts();
        $counts = DB::table('ports_fdb')->select('port_id', DB::raw('count(distinct mac_address) as macs'))
            ->groupBy('port_id')->pluck('macs', 'port_id')->map(fn ($c) => (int) $c)->all();

        $rows = DB::table('ports_fdb')
            ->select(['device_id', 'mac_address', 'vlan', DB::raw('count(distinct port_id) as ports')])
            ->groupBy('device_id', 'mac_address', 'vlan')
            ->having('ports', '>', 1)
            ->limit(500)
            ->get();

        $issues = [];
        foreach ($rows as $row) {
            $ports = DB::table('ports_fdb')->where('device_id', $row->device_id)->where('mac_address', $row->mac_address)
                ->when($row->vlan !== null, fn ($q) => $q->where('vlan', $row->vlan))
                ->pluck('port_id')->map(fn ($id) => (int) $id)->unique()
                ->filter(fn ($id) => ! isset($uplinks[$id]) && ($counts[$id] ?? 0) <= EndpointInventory::UPLINK_MAC_COUNT)
                ->values()->all();
            if (count($ports) < 2) {
                continue;
            }

            $mac = $this->inventory->normalize($row->mac_address) ?? (string) $row->mac_address;
            $readable = implode(':', str_split($mac, 2));
            $issues[] = new Issue(
                type: 'mac_flap',
                severity: 'warning',
                title: sprintf('MAC %s is on %d access ports of %s at once (%s): a loop between these ports or a duplicated MAC', $readable, count($ports), $this->deviceName((int) $row->device_id), implode(', ', array_map(fn ($id) => $this->portName($id), $ports))),
                key: $row->device_id . ':' . $mac,
                deviceId: (int) $row->device_id,
                portId: $ports[0],
                details: ['mac' => $readable, 'ports' => $ports, 'vlan' => $row->vlan, 'advice' => 'Check what is connected to these ports; a small switch, hub or cable linking them creates a loop.'],
            );
        }

        return $issues;
    }

    /**
     * Loop related syslog messages received since the last run.
     *
     * @return Issue[]
     */
    public function syslogLoops(): array
    {
        $last = $this->state->get('syslog_seq');
        $max = (int) DB::table('syslog')->max('seq');
        if ($last === null) {
            $this->state->put('syslog_seq', $max); // start from now, not from old history

            return [];
        }

        // one open issue per device and kind while messages keep arriving, so a flood of messages is one alert
        $recent = (array) ($this->state->get('syslog_recent') ?? []);
        $rows = DB::table('syslog')->where('seq', '>', (int) $last)->orderBy('seq')->limit(5000)->get(['seq', 'device_id', 'timestamp', 'program', 'msg']);
        foreach ($rows as $row) {
            foreach (self::SYSLOG_PATTERNS as [$regex, $severity, $what]) {
                if (preg_match($regex, $row->program . ' ' . $row->msg)) {
                    $key = $row->device_id . ':' . md5($what);
                    $recent[$key] = [
                        'device_id' => (int) $row->device_id,
                        'severity' => $severity,
                        'what' => $what,
                        'message' => mb_substr(trim((string) $row->msg), 0, 500),
                        'program' => (string) $row->program,
                        'time' => (string) $row->timestamp,
                        'seen' => time(),
                        'count' => (int) ($recent[$key]['count'] ?? 0) + 1,
                    ];
                    break;
                }
            }
        }
        $this->state->put('syslog_seq', $rows->isEmpty() ? max((int) $last, $max) : (int) $rows->last()->seq);

        $issues = [];
        $cutoff = time() - self::SYSLOG_OPEN_MINUTES * 60;
        foreach ($recent as $key => $entry) {
            if ((int) $entry['seen'] < $cutoff) {
                unset($recent[$key]); // quiet for a while: the issue resolves

                continue;
            }
            $issues[] = new Issue(
                type: 'syslog_loop',
                severity: (string) $entry['severity'],
                title: sprintf('%s reports %s: %s', $this->deviceName((int) $entry['device_id']), $entry['what'], mb_substr((string) $entry['message'], 0, 160)),
                key: (string) $key,
                deviceId: (int) $entry['device_id'] ?: null,
                details: [
                    'message' => $entry['message'],
                    'program' => $entry['program'],
                    'time' => $entry['time'],
                    'messages' => $entry['count'],
                    'advice' => 'Check the ports named in the message for a loop: a cable between two ports, an unmanaged switch or a bridged device. The switch may already have shut a port to protect the network.',
                ],
            );
        }
        $this->state->put('syslog_recent', $recent);

        return $issues;
    }

    /**
     * Many end devices behind one access port, which is not an access point or a virtualisation host.
     *
     * @return Issue[]
     */
    public function unmanagedSwitches(): array
    {
        $limit = $this->settings->unmanagedSwitchMacs();
        $rows = DB::table('ahuva_endpoints')
            ->where('indirect', 0)
            ->whereNotNull('port_id')
            ->where('last_seen', '>', now()->subHours(2))
            ->select(['port_id', 'device_id', DB::raw('count(*) as devices'), DB::raw("sum(case when device_type in ('virtual-machine') then 1 else 0 end) as vms"), DB::raw("sum(case when device_type in ('wireless-ap') then 1 else 0 end) as aps")])
            ->groupBy('port_id', 'device_id')
            ->having('devices', '>=', $limit)
            ->get();

        $apPorts = DB::table('links')->where('active', 1)
            ->where(fn ($q) => $q->whereNull('remote_device_id')->orWhere('remote_device_id', 0))
            ->where(function ($q): void {
                foreach (['remote_platform', 'remote_version'] as $column) {
                    $q->orWhere($column, 'like', '%access point%')->orWhere($column, 'like', '%UniFi%')->orWhere($column, 'like', '%Aironet%')
                        ->orWhere($column, 'like', '%AP %')->orWhere($column, 'like', '%cAP%')->orWhere($column, 'like', '%Instant On%');
                }
            })
            ->pluck('local_port_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();

        $issues = [];
        foreach ($rows as $row) {
            if ((int) $row->aps > 0 || isset($apPorts[(int) $row->port_id]) || (int) $row->vms >= (int) $row->devices / 2) {
                continue; // access points and hypervisors carry many MAC addresses legitimately
            }
            $issues[] = new Issue(
                type: 'unmanaged_switch',
                severity: 'info',
                title: sprintf('Possible unmanaged switch or hub on %s port %s: %d devices behind one access port', $this->deviceName((int) $row->device_id), $this->portName((int) $row->port_id), (int) $row->devices),
                key: (string) $row->port_id,
                deviceId: (int) $row->device_id,
                portId: (int) $row->port_id,
                details: ['devices' => (int) $row->devices, 'advice' => 'Unmanaged switches and hubs are invisible to monitoring and can create loops. Replace with a managed switch or enable loop protection on this port.'],
            );
        }

        return $issues;
    }

    /**
     * Links that disappeared (ongoing until they return) and new neighbours (one-off events).
     *
     * @return Issue[]
     */
    public function topologyChanges(): array
    {
        $skeleton = $this->topology->skeleton();
        $known = (array) $this->state->get('known_links', []);
        $baseline = $known === [];
        $now = time();
        $issues = [];

        foreach ($skeleton['edges'] as $key => $edge) {
            if (! $baseline && ! isset($known[$key])) {
                $issues[] = new Issue(
                    type: 'neighbour_new',
                    severity: 'info',
                    title: sprintf('New link: %s ↔ %s (%s)', $skeleton['nodes'][$edge['from']] ?? $edge['from'], $skeleton['nodes'][$edge['to']] ?? $edge['to'], $edge['label']),
                    key: $key,
                    deviceId: (int) substr((string) $edge['from'], 1),
                    portId: $edge['from_port_id'],
                    remoteDeviceId: (int) substr((string) $edge['to'], 1),
                    remotePortId: $edge['to_port_id'],
                    details: ['link' => $edge['label']],
                );
            }
            $known[$key] = ['seen' => $now] + $edge;
        }

        foreach ($known as $key => $edge) {
            if (isset($skeleton['edges'][$key])) {
                continue;
            }
            // forget links that have been gone for a week, or whose devices were removed
            if ($now - (int) $edge['seen'] > 7 * 86400 || ! isset($skeleton['nodes'][$edge['from']]) || ! isset($skeleton['nodes'][$edge['to']])) {
                unset($known[$key]);

                continue;
            }
            $issues[] = new Issue(
                type: 'link_lost',
                severity: 'warning',
                title: sprintf('Link lost: %s ↔ %s (%s)', $skeleton['nodes'][$edge['from']] ?? $edge['from'], $skeleton['nodes'][$edge['to']] ?? $edge['to'], $edge['label'] ?? ''),
                key: (string) $key,
                deviceId: (int) substr((string) $edge['from'], 1),
                portId: $edge['from_port_id'] ?? null,
                remoteDeviceId: (int) substr((string) $edge['to'], 1),
                remotePortId: $edge['to_port_id'] ?? null,
                details: ['link' => $edge['label'] ?? '', 'last_seen' => date('c', (int) $edge['seen'])],
            );
        }

        $this->state->put('known_links', $known);

        return $issues;
    }

    private function deviceName(int $deviceId): string
    {
        return Names::deviceById($deviceId);
    }

    private function portName(int $portId): string
    {
        static $cache = [];
        if (! $portId) {
            return '';
        }

        return $cache[$portId] ??= (string) (DB::table('ports')->where('port_id', $portId)->selectRaw("COALESCE(NULLIF(ifName, ''), ifDescr) as name")->value('name') ?? $portId);
    }
}
