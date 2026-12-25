<?php

/**
 * TopologyBuilder.php
 *
 * Builds the network topology graph shown on the Topology page and used for
 * change detection.
 *
 *  - Physical (L2) view: monitored devices joined by the links their LLDP/CDP
 *    neighbour tables report, plus links inferred from MAC address tables for
 *    devices that do not speak LLDP (printers, UPS, cameras, ...). Each link
 *    carries live utilisation, speed, status and spanning tree state.
 *    End devices from the MAC tables can be attached to their switch ports.
 *  - Logical (L3) view: devices joined to the IP subnets they have addresses in.
 *
 * Devices get a tier (core, distribution, access, ...) from a breadth first
 * walk that starts at the spanning tree root or the routers, which the page
 * uses for its layered layout.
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

namespace App\Services\Ahuva\Topology;

use App\Models\AhuvaEndpoint;
use App\Models\Device;
use App\Models\User;
use App\Services\Ahuva\Discovery\EndpointInventory;
use App\Services\Ahuva\Fingerprint\DeviceType;
use App\Services\Ahuva\Names;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TopologyBuilder
{
    /** End devices drawn individually per port; more than this are drawn as one group. */
    public const int MAX_ENDPOINTS_PER_PORT = 6;

    /** Upper limit of end device nodes on one map, so huge sites stay usable. */
    public const int MAX_ENDPOINT_NODES = 1500;

    public function __construct(
        private readonly EndpointInventory $inventory,
    ) {
    }

    /**
     * @param  array{view?: string, endpoints?: bool, group?: int|null}  $options
     * @return array{nodes: array<int, array<string, mixed>>, edges: array<int, array<string, mixed>>, meta: array<string, mixed>}
     */
    public function build(?User $user = null, array $options = []): array
    {
        $view = ($options['view'] ?? 'l2') === 'l3' ? 'l3' : 'l2';
        $devices = $this->devices($user, $options['group'] ?? null);

        if ($view === 'l3') {
            return $this->l3($devices);
        }

        $nodes = [];
        foreach ($devices as $device) {
            $nodes['d' . $device->device_id] = $this->deviceNode($device);
        }

        $edges = $this->physicalLinks($devices);
        $edges = array_merge($edges, $this->inferredLinks($devices, $edges));

        $this->assignTiers($nodes, $edges, $devices);

        $endpointStats = ['shown' => 0, 'total' => 0, 'grouped_ports' => 0];
        if (! empty($options['endpoints'])) {
            [$endpointNodes, $endpointEdges, $endpointStats] = $this->endpoints($devices, $nodes);
            $nodes = array_merge($nodes, $endpointNodes);
            $edges = array_merge($edges, $endpointEdges);
        }

        return [
            'nodes' => array_values($nodes),
            'edges' => array_values($edges),
            'meta' => [
                'view' => 'l2',
                'generated_at' => now()->toIso8601String(),
                'devices' => $devices->count(),
                'links' => count(array_filter($edges, fn ($e) => ($e['kind'] ?? '') !== 'endpoint')),
                'endpoints' => $endpointStats,
            ],
        ];
    }

    /**
     * Device ids and link keys only, for snapshots and change detection.
     *
     * @return array{nodes: array<string, string>, edges: array<string, array<string, mixed>>}
     */
    public function skeleton(): array
    {
        $devices = $this->devices(null, null);
        $nodes = [];
        foreach ($devices as $device) {
            $nodes['d' . $device->device_id] = Names::device($device);
        }

        $edges = [];
        foreach ($this->physicalLinks($devices) as $edge) {
            $edges[$edge['key']] = ['from' => $edge['from'], 'to' => $edge['to'], 'label' => $edge['label'], 'from_port_id' => $edge['from_port_id'], 'to_port_id' => $edge['to_port_id']];
        }

        return ['nodes' => $nodes, 'edges' => $edges];
    }

    /**
     * @return Collection<int, Device>
     */
    private function devices(?User $user, ?int $groupId): Collection
    {
        $query = Device::query()->with('location');
        if ($user !== null) {
            $query->hasAccess($user);
        }
        if ($groupId) {
            $query->whereHas('groups', fn ($q) => $q->where('device_groups.id', $groupId));
        }

        return $query->get()->keyBy('device_id');
    }

    /**
     * @return array<string, mixed>
     */
    private function deviceNode(Device $device): array
    {
        $type = DeviceType::fromMonitoredDevice($device->type, $device->os);
        if ($type === DeviceType::Unknown) {
            $type = DeviceType::Server;
        }

        $status = match (true) {
            (bool) $device->disabled => 'disabled',
            (bool) $device->ignore => 'ignored',
            ! $device->status => 'down',
            default => 'up',
        };

        return [
            'id' => 'd' . $device->device_id,
            'kind' => 'device',
            'device_id' => $device->device_id,
            'label' => Names::device($device),
            'type' => $type->value,
            'type_label' => $type->label(),
            'glyph' => $type->glyph(),
            'status' => $status,
            'os' => $device->os,
            'hardware' => $device->hardware,
            'ip' => $device->overwrite_ip ?: $device->ip,
            'location' => $device->location?->display(),
            'url' => url('device/' . $device->device_id),
            'tier' => null,
        ];
    }

    /**
     * Links reported by LLDP/CDP/FDP/EDP between two monitored devices, one edge per cable.
     *
     * @param  Collection<int, Device>  $devices
     * @return array<string, array<string, mixed>>
     */
    private function physicalLinks(Collection $devices): array
    {
        $ids = $devices->keys()->all();
        if ($ids === []) {
            return [];
        }

        $links = DB::table('links')
            ->where('active', 1)
            ->whereIn('local_device_id', $ids)
            ->whereIn('remote_device_id', $ids)
            ->whereColumn('local_device_id', '!=', 'remote_device_id')
            ->get(['local_device_id', 'local_port_id', 'remote_device_id', 'remote_port_id', 'remote_port', 'protocol']);

        $portIds = $links->pluck('local_port_id')->merge($links->pluck('remote_port_id'))->filter()->unique()->values()->all();
        $ports = $this->ports($portIds);
        $stp = $this->stpStates($portIds);
        $lagMembers = $this->lagMembers($portIds);

        $edges = [];
        foreach ($links as $link) {
            $a = ['device' => (int) $link->local_device_id, 'port' => (int) $link->local_port_id];
            $b = ['device' => (int) $link->remote_device_id, 'port' => (int) $link->remote_port_id];
            // one key per cable, whichever side reported it
            [$first, $second] = ($a['device'] < $b['device'] || ($a['device'] === $b['device'] && $a['port'] <= $b['port'])) ? [$a, $b] : [$b, $a];
            $key = "{$first['device']}:{$first['port']}-{$second['device']}:{$second['port']}";
            // a link seen from one side only may not know the far port: match it to the other side's report
            if ($second['port'] === 0 || $first['port'] === 0) {
                $key = $this->mergeHalfLink($edges, $first, $second) ?? $key;
            }
            if (isset($edges[$key])) {
                continue;
            }

            $from = $ports[$first['port']] ?? null;
            $to = $ports[$second['port']] ?? null;
            $speed = min(array_filter([(int) ($from->ifSpeed ?? 0), (int) ($to->ifSpeed ?? 0)]) ?: [0]);
            $utilization = $this->utilization($from, $speed, $to);
            $blocking = in_array($stp[$first['port']] ?? null, ['blocking', 'discarding', 'broken', 'disabled'], true)
                || in_array($stp[$second['port']] ?? null, ['blocking', 'discarding', 'broken', 'disabled'], true);
            $down = ($from && $from->ifOperStatus !== 'up') || ($to && $to->ifOperStatus !== 'up');

            $edges[$key] = [
                'id' => 'l' . $key,
                'key' => $key,
                'kind' => 'link',
                'from' => 'd' . $first['device'],
                'to' => 'd' . $second['device'],
                'from_port_id' => $first['port'] ?: null,
                'to_port_id' => $second['port'] ?: null,
                'from_port' => $from ? ($from->ifName ?: $from->ifDescr) : null,
                'to_port' => $to ? ($to->ifName ?: $to->ifDescr) : ($link->remote_port ?: null),
                'label' => trim(($from ? ($from->ifName ?: $from->ifDescr) : '?') . ' ↔ ' . ($to ? ($to->ifName ?: $to->ifDescr) : ($link->remote_port ?: '?'))),
                'protocol' => strtoupper((string) $link->protocol),
                'speed' => $speed,
                'speed_label' => $this->speedLabel($speed),
                'utilization' => $utilization,
                'status' => $down ? 'down' : ($blocking ? 'blocking' : 'up'),
                'lag' => isset($lagMembers[$first['port']]) || isset($lagMembers[$second['port']]),
            ];
        }

        return $edges;
    }

    /**
     * Links found in MAC address tables: a monitored device that does not speak LLDP,
     * plugged straight into an access port of a monitored switch.
     *
     * @param  Collection<int, Device>  $devices
     * @param  array<string, array<string, mixed>>  $existing
     * @return array<string, array<string, mixed>>
     */
    private function inferredLinks(Collection $devices, array $existing): array
    {
        $linked = [];
        foreach ($existing as $edge) {
            $linked[$edge['from']] = true;
            $linked[$edge['to']] = true;
        }

        // MAC address of each monitored device: its interfaces, and the ARP entry of its management IP
        $deviceMacs = [];
        foreach ($this->inventory->infrastructureMacs() as $mac => $deviceId) {
            if ($devices->has($deviceId)) {
                $deviceMacs[$mac] = $deviceId;
            }
        }
        $byIp = [];
        foreach ($devices as $device) {
            $ip = $device->overwrite_ip ?: ($device->ip ? @inet_ntop($device->ip) : null);
            if ($ip) {
                $byIp[$ip] = $device->device_id;
            }
        }
        if ($byIp !== []) {
            foreach (DB::table('ipv4_mac')->whereIn('ipv4_address', array_keys($byIp))->get(['ipv4_address', 'mac_address']) as $row) {
                $mac = $this->inventory->normalize($row->mac_address);
                if ($mac !== null) {
                    $deviceMacs[$mac] ??= $byIp[$row->ipv4_address];
                }
            }
        }
        if ($deviceMacs === []) {
            return [];
        }

        $uplinks = $this->inventory->uplinkPorts();
        $counts = DB::table('ports_fdb')->select('port_id', DB::raw('count(distinct mac_address) as macs'))
            ->groupBy('port_id')->pluck('macs', 'port_id')->map(fn ($c) => (int) $c)->all();

        $edges = [];
        foreach (DB::table('ports_fdb')->whereIn('device_id', $devices->keys()->all())->get(['device_id', 'port_id', 'mac_address']) as $row) {
            $mac = $this->inventory->normalize($row->mac_address);
            $target = $mac !== null ? ($deviceMacs[$mac] ?? null) : null;
            $port = (int) $row->port_id;
            $switch = (int) $row->device_id;
            if ($target === null || $target === $switch || isset($uplinks[$port]) || ($counts[$port] ?? 0) > 2) {
                continue;
            }
            if (isset($linked['d' . $target]) && isset($linked['d' . $switch]) && $this->connected($existing, 'd' . $switch, 'd' . $target)) {
                continue;
            }

            $key = "mac:$switch:$port-$target";
            if (isset($edges[$key])) {
                continue;
            }
            $portRow = $this->ports([$port])[$port] ?? null;
            $edges[$key] = [
                'id' => 'l' . $key,
                'key' => $key,
                'kind' => 'inferred',
                'from' => 'd' . $switch,
                'to' => 'd' . $target,
                'from_port_id' => $port,
                'to_port_id' => null,
                'from_port' => $portRow ? ($portRow->ifName ?: $portRow->ifDescr) : null,
                'to_port' => null,
                'label' => $portRow ? ($portRow->ifName ?: $portRow->ifDescr) : '',
                'protocol' => 'MAC table',
                'speed' => (int) ($portRow->ifSpeed ?? 0),
                'speed_label' => $this->speedLabel((int) ($portRow->ifSpeed ?? 0)),
                'utilization' => $this->utilization($portRow, (int) ($portRow->ifSpeed ?? 0)),
                'status' => $portRow && $portRow->ifOperStatus !== 'up' ? 'down' : 'up',
                'lag' => false,
            ];
        }

        return $edges;
    }

    /**
     * End devices attached to their switch ports.
     *
     * @param  Collection<int, Device>  $devices
     * @param  array<string, array<string, mixed>>  $deviceNodes
     * @return array{0: array<string, array<string, mixed>>, 1: array<string, array<string, mixed>>, 2: array<string, int>}
     */
    private function endpoints(Collection $devices, array $deviceNodes): array
    {
        $endpoints = AhuvaEndpoint::query()
            ->whereIn('device_id', $devices->keys()->all())
            ->whereNotNull('port_id')
            ->orderBy('indirect')
            ->get();

        $ports = $this->ports($endpoints->pluck('port_id')->unique()->values()->all());
        $byPort = $endpoints->groupBy('port_id');

        $nodes = [];
        $edges = [];
        $shown = 0;
        $grouped = 0;
        foreach ($byPort as $portId => $list) {
            $portId = (int) $portId;
            $switchNode = 'd' . $list->first()->device_id;
            if (! isset($deviceNodes[$switchNode])) {
                continue;
            }
            $tier = ($deviceNodes[$switchNode]['tier'] ?? 0) + 1;
            $port = $ports[$portId] ?? null;
            $portName = $port ? ($port->ifName ?: $port->ifDescr) : (string) $portId;
            $indirect = (bool) $list->first()->indirect;

            if ($list->count() > self::MAX_ENDPOINTS_PER_PORT || $shown >= self::MAX_ENDPOINT_NODES) {
                $grouped++;
                $types = $list->countBy('device_type')->sortDesc();
                $nodes['p' . $portId] = [
                    'id' => 'p' . $portId,
                    'kind' => 'endpoint-group',
                    'port_id' => $portId,
                    'label' => $list->count() . ' devices',
                    'type' => 'switch',
                    'type_label' => $indirect ? 'Devices behind this port' : 'Possible unmanaged switch / hub',
                    'glyph' => DeviceType::Switch->glyph(),
                    'status' => 'group',
                    'summary' => $types->map(fn ($count, $type) => ($count . ' × ' . (DeviceType::tryFrom($type) ?? DeviceType::Unknown)->label()))->values()->all(),
                    'tier' => $tier,
                ];
                $edges['e-p' . $portId] = $this->endpointEdge($switchNode, 'p' . $portId, $portId, $portName, $port, $indirect);

                continue;
            }

            foreach ($list as $endpoint) {
                $type = $endpoint->type();
                $id = 'e' . $endpoint->id;
                $nodes[$id] = [
                    'id' => $id,
                    'kind' => 'endpoint',
                    'endpoint_id' => $endpoint->id,
                    'label' => $endpoint->hostname ?: $endpoint->netbios_name ?: $endpoint->ip_address ?: $endpoint->readableMac(),
                    'type' => $type->value,
                    'type_label' => $type->label(),
                    'glyph' => $type->glyph(),
                    'status' => $endpoint->last_seen && $endpoint->last_seen->lt(now()->subHours(2)) ? 'stale' : 'up',
                    'brand' => $endpoint->brand,
                    'vendor' => $endpoint->vendor,
                    'mac' => $endpoint->readableMac(),
                    'ip' => $endpoint->ip_address,
                    'vlan' => $endpoint->vlan,
                    'confidence' => $endpoint->type_confidence,
                    'reasons' => $endpoint->type_reasons,
                    'indirect' => $indirect,
                    'port' => $portName,
                    'tier' => $tier,
                ];
                $edges['e-' . $id] = $this->endpointEdge($switchNode, $id, $portId, $portName, $port, $indirect);
                $shown++;
            }
        }

        return [$nodes, $edges, ['shown' => $shown, 'total' => $endpoints->count(), 'grouped_ports' => $grouped]];
    }

    /**
     * @return array<string, mixed>
     */
    private function endpointEdge(string $from, string $to, int $portId, string $portName, ?object $port, bool $indirect): array
    {
        return [
            'id' => 'e-' . $to,
            'key' => "endpoint:$portId:$to",
            'kind' => 'endpoint',
            'from' => $from,
            'to' => $to,
            'from_port_id' => $portId,
            'from_port' => $portName,
            'label' => $portName,
            'speed' => (int) ($port->ifSpeed ?? 0),
            'speed_label' => $this->speedLabel((int) ($port->ifSpeed ?? 0)),
            'utilization' => $this->utilization($port, (int) ($port->ifSpeed ?? 0)),
            'status' => $port && $port->ifOperStatus !== 'up' ? 'down' : 'up',
            'indirect' => $indirect,
        ];
    }

    /**
     * Layer 3: devices joined to the subnets they have addresses in.
     *
     * @param  Collection<int, Device>  $devices
     * @return array{nodes: array<int, array<string, mixed>>, edges: array<int, array<string, mixed>>, meta: array<string, mixed>}
     */
    private function l3(Collection $devices): array
    {
        $rows = DB::table('ipv4_addresses')
            ->join('ports', 'ports.port_id', '=', 'ipv4_addresses.port_id')
            ->leftJoin('ipv4_networks', 'ipv4_networks.ipv4_network_id', '=', 'ipv4_addresses.ipv4_network_id')
            ->whereIn('ports.device_id', $devices->keys()->all())
            ->where('ipv4_addresses.ipv4_prefixlen', '<', 32)
            ->where('ports.ifType', '!=', 'softwareLoopback')
            ->where(fn ($q) => $q->where('ipv4_addresses.ipv4_address', 'not like', '127.%')->orWhere('ipv4_addresses.ipv4_prefixlen', '>', 8))
            ->where('ipv4_addresses.ipv4_address', 'not like', '169.254.%')
            ->get(['ports.device_id', 'ports.port_id', 'ports.ifName', 'ports.ifDescr', 'ports.ifOperStatus', 'ipv4_addresses.ipv4_address', 'ipv4_addresses.ipv4_prefixlen', 'ipv4_addresses.ipv4_network_id', 'ipv4_networks.ipv4_network']);

        $nodes = [];
        $edges = [];
        $subnetMembers = [];
        foreach ($rows as $row) {
            $network = $row->ipv4_network ?: ($row->ipv4_address . '/' . $row->ipv4_prefixlen);
            $netId = 'n' . ($row->ipv4_network_id ?: md5($network));
            $subnetMembers[$netId][(int) $row->device_id] = true;
            $nodes[$netId] ??= [
                'id' => $netId,
                'kind' => 'subnet',
                'label' => $network,
                'type' => 'subnet',
                'type_label' => 'IP subnet',
                'glyph' => "\u{f0c2}",
                'status' => 'up',
                'tier' => 1,
            ];
            $deviceNode = 'd' . $row->device_id;
            if (! isset($nodes[$deviceNode]) && $devices->has($row->device_id)) {
                $nodes[$deviceNode] = $this->deviceNode($devices[$row->device_id]);
            }
            $edgeId = "l3:$row->port_id:$netId";
            $edges[$edgeId] = [
                'id' => $edgeId,
                'key' => $edgeId,
                'kind' => 'l3',
                'from' => $deviceNode,
                'to' => $netId,
                'from_port_id' => (int) $row->port_id,
                'label' => trim(($row->ifName ?: $row->ifDescr) . ' ' . $row->ipv4_address),
                'status' => $row->ifOperStatus === 'up' ? 'up' : 'down',
                'utilization' => null,
                'speed' => 0,
            ];
        }

        // routers (in two or more subnets) on top, other devices below their subnet
        $membership = [];
        foreach ($subnetMembers as $members) {
            foreach (array_keys($members) as $deviceId) {
                $membership[$deviceId] = ($membership[$deviceId] ?? 0) + 1;
            }
        }
        foreach ($nodes as $id => $node) {
            if ($node['kind'] === 'device') {
                $nodes[$id]['tier'] = ($membership[$node['device_id']] ?? 0) > 1 ? 0 : 2;
            }
        }

        return [
            'nodes' => array_values($nodes),
            'edges' => array_values($edges),
            'meta' => [
                'view' => 'l3',
                'generated_at' => now()->toIso8601String(),
                'devices' => count(array_filter($nodes, fn ($n) => $n['kind'] === 'device')),
                'subnets' => count($subnetMembers),
                'links' => count($edges),
                'endpoints' => ['shown' => 0, 'total' => 0, 'grouped_ports' => 0],
            ],
        ];
    }

    /**
     * Tier 0 = core (spanning tree root, routers, firewalls or the best connected switch), then by hops.
     *
     * @param  array<array-key, array<string, mixed>>  $nodes
     * @param  array<array-key, array<string, mixed>>  $edges
     * @param  Collection<int, Device>  $devices
     */
    private function assignTiers(array &$nodes, array $edges, Collection $devices): void
    {
        $adjacency = [];
        foreach ($edges as $edge) {
            $adjacency[$edge['from']][$edge['to']] = true;
            $adjacency[$edge['to']][$edge['from']] = true;
        }

        $stpRoots = DB::table('stp')->where('rootBridge', 1)->whereIn('device_id', $devices->keys()->all())
            ->pluck('device_id')->map(fn ($id) => 'd' . $id)->unique()->all();

        $remaining = array_fill_keys(array_keys($nodes), true);
        while ($remaining !== []) {
            // pick roots for the next connected part of the network
            $candidates = array_intersect_key($nodes, $remaining);
            $roots = array_values(array_filter($stpRoots, fn ($id) => isset($remaining[$id])));
            if ($roots === []) {
                $roots = array_values(array_map(fn ($n) => $n['id'], array_filter($candidates, fn ($n) => in_array($n['type'], ['router', 'firewall'], true) && isset($adjacency[$n['id']]))));
            }
            if ($roots === []) {
                uasort($candidates, fn ($a, $b) => count($adjacency[$b['id']] ?? []) <=> count($adjacency[$a['id']] ?? []));
                $roots = [array_key_first($candidates)];
            }

            $queue = [];
            foreach ($roots as $root) {
                $nodes[$root]['tier'] = 0;
                unset($remaining[$root]);
                $queue[] = $root;
            }
            while ($queue !== []) {
                $current = array_shift($queue);
                foreach (array_keys($adjacency[$current] ?? []) as $next) {
                    if (isset($remaining[$next])) {
                        $nodes[$next]['tier'] = $nodes[$current]['tier'] + 1;
                        unset($remaining[$next]);
                        $queue[] = $next;
                    }
                }
            }
        }
    }

    /**
     * @param  int[]  $portIds
     * @return array<int, object>
     */
    private function ports(array $portIds): array
    {
        if ($portIds === []) {
            return [];
        }

        $rows = [];
        foreach (array_chunk($portIds, 1000) as $chunk) {
            foreach (DB::table('ports')->whereIn('port_id', $chunk)->get(['port_id', 'ifName', 'ifDescr', 'ifSpeed', 'ifOperStatus', 'ifInOctets_rate', 'ifOutOctets_rate']) as $row) {
                $rows[(int) $row->port_id] = $row;
            }
        }

        return $rows;
    }

    /**
     * Spanning tree state per port (worst state over all VLANs).
     *
     * @param  int[]  $portIds
     * @return array<int, string>
     */
    private function stpStates(array $portIds): array
    {
        if ($portIds === []) {
            return [];
        }

        $states = [];
        foreach (DB::table('ports_stp')->whereIn('port_id', $portIds)->get(['port_id', 'state']) as $row) {
            $state = strtolower((string) $row->state);
            if (! isset($states[(int) $row->port_id]) || $state !== 'forwarding') {
                $states[(int) $row->port_id] = $state;
            }
        }

        return $states;
    }

    /**
     * @param  int[]  $portIds
     * @return array<int, bool>
     */
    private function lagMembers(array $portIds): array
    {
        if ($portIds === []) {
            return [];
        }

        return DB::table('ports_stack')->join('ports', 'ports.port_id', '=', 'ports_stack.high_port_id')
            ->whereIn('ports_stack.low_port_id', $portIds)
            ->whereIn('ports.ifType', ['ieee8023adLag', 'propMultiplexor'])
            ->pluck('ports_stack.low_port_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    /**
     * Highest utilisation in percent of either direction of either end.
     */
    private function utilization(?object $port, int $speed, ?object $other = null): ?float
    {
        if ($speed <= 0) {
            return null;
        }

        $bits = 0;
        foreach (array_filter([$port, $other]) as $p) {
            $bits = max($bits, (float) ($p->ifInOctets_rate ?? 0) * 8, (float) ($p->ifOutOctets_rate ?? 0) * 8);
        }

        return round(min(100, $bits / $speed * 100), 1);
    }

    private function speedLabel(int $speed): string
    {
        return match (true) {
            $speed >= 1_000_000_000 => round($speed / 1_000_000_000, 1) . ' Gbps',
            $speed >= 1_000_000 => round($speed / 1_000_000) . ' Mbps',
            $speed > 0 => round($speed / 1000) . ' kbps',
            default => '',
        };
    }

    /**
     * @param  array<string, array<string, mixed>>  $edges
     */
    private function connected(array $edges, string $a, string $b): bool
    {
        foreach ($edges as $edge) {
            if (($edge['from'] === $a && $edge['to'] === $b) || ($edge['from'] === $b && $edge['to'] === $a)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A link reported by one side without the far port: reuse the edge reported by the other side.
     *
     * @param  array<string, array<string, mixed>>  $edges
     * @param  array{device: int, port: int}  $first
     * @param  array{device: int, port: int}  $second
     */
    private function mergeHalfLink(array $edges, array $first, array $second): ?string
    {
        foreach ($edges as $key => $edge) {
            if ($edge['from'] === 'd' . $first['device'] && $edge['to'] === 'd' . $second['device']
                && ($first['port'] === 0 || $edge['from_port_id'] === $first['port'])
                && ($second['port'] === 0 || $edge['to_port_id'] === $second['port'])) {
                return $key;
            }
        }

        return null;
    }
}
