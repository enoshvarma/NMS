<?php

/**
 * EndpointInventory.php
 *
 * Builds the list of end devices (PCs, phones, printers, cameras, ...) from
 * the MAC address tables of the monitored switches. For every MAC address it
 * works out the access port the device is really plugged into, ignoring the
 * uplinks between switches, adds the IP address from the ARP tables and the
 * brand from the MAC vendor database, identifies the device type, and reports
 * devices that are new on the network or moved to another port.
 *
 * Everything here reads data Ahuva NMS already collected; it sends nothing
 * to the network.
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

namespace App\Services\Ahuva\Discovery;

use App\Models\AhuvaDiscoveredHost;
use App\Models\AhuvaEndpoint;
use App\Services\Ahuva\AhuvaSettings;
use App\Services\Ahuva\Fingerprint\DeviceClassifier;
use App\Services\Ahuva\Fingerprint\Evidence;
use App\Services\Ahuva\Health\Issue;
use Illuminate\Support\Facades\DB;
use LibreNMS\Util\Mac;

class EndpointInventory
{
    /** A port with more MAC addresses than this behaves like an uplink, not an access port. */
    public const int UPLINK_MAC_COUNT = 30;

    public function __construct(
        private readonly DeviceClassifier $classifier,
        private readonly AhuvaSettings $settings,
    ) {
    }

    /**
     * @return array{endpoints: int, new: int, moved: int, removed: int, issues: Issue[]}
     */
    public function refresh(): array
    {
        $now = now();
        $infraMacs = $this->infrastructureMacs();
        $uplinks = $this->uplinkPorts();
        $portCounts = DB::table('ports_fdb')->select('port_id', DB::raw('count(distinct mac_address) as macs'))
            ->groupBy('port_id')->pluck('macs', 'port_id')->map(fn ($c) => (int) $c)->all();

        // best placement for every MAC address
        $placement = [];
        foreach (DB::table('ports_fdb')->select(['port_id', 'device_id', 'mac_address', 'vlan', 'updated_at'])->orderBy('ports_fdb_id')->cursor() as $row) {
            $mac = $this->normalize($row->mac_address);
            if ($mac === null || isset($infraMacs[$mac]) || $this->isSpecial($mac)) {
                continue;
            }

            $port = (int) $row->port_id;
            $isUplink = isset($uplinks[$port]) || ($portCounts[$port] ?? 0) > self::UPLINK_MAC_COUNT;
            $candidate = [
                'device_id' => (int) $row->device_id,
                'port_id' => $port,
                'vlan' => $row->vlan !== null ? (int) $row->vlan : null,
                'indirect' => $isUplink,
                'macs' => $portCounts[$port] ?? 1,
            ];

            $current = $placement[$mac] ?? null;
            if ($current === null
                || ($current['indirect'] && ! $candidate['indirect'])
                || ($current['indirect'] === $candidate['indirect'] && $candidate['macs'] < $current['macs'])) {
                $placement[$mac] = $candidate;
            }
        }

        $ips = $this->ipsByMac();
        $platforms = $this->lldpPlatformsByPort();
        $scanned = $this->scanDataByMacAndIp();
        $baseline = ! AhuvaEndpoint::query()->exists(); // first run: learn the network quietly

        $issues = [];
        $stats = ['endpoints' => count($placement), 'new' => 0, 'moved' => 0, 'removed' => 0];

        $existing = AhuvaEndpoint::query()->get()->keyBy('mac_address');
        foreach ($placement as $mac => $place) {
            /** @var AhuvaEndpoint|null $endpoint */
            $endpoint = $existing->get($mac);
            $isNew = $endpoint === null;
            $endpoint ??= new AhuvaEndpoint(['mac_address' => $mac, 'first_seen' => $now]);

            $ip = $ips[$mac] ?? $endpoint->ip_address;
            $scan = $scanned['mac'][$mac] ?? ($ip !== null ? ($scanned['ip'][$ip] ?? null) : null);

            if (! $isNew && $endpoint->port_id && $endpoint->port_id !== $place['port_id'] && ! $place['indirect'] && ! $endpoint->indirect) {
                $endpoint->previous_port_id = $endpoint->port_id;
                $endpoint->move_count = (int) $endpoint->move_count + 1;
                $endpoint->last_moved_at = $now;
                $stats['moved']++;
                $issues[] = new Issue(
                    type: 'endpoint_moved',
                    severity: 'info',
                    title: sprintf('Device %s moved from port %s to %s', $this->label($endpoint, $mac), $this->portName($endpoint->port_id), $this->portName($place['port_id'])),
                    key: $mac . ':' . $place['port_id'],
                    deviceId: $place['device_id'],
                    portId: $place['port_id'],
                    details: ['mac' => $mac, 'from_port_id' => $endpoint->port_id, 'to_port_id' => $place['port_id']],
                );
            }

            $vendor = Mac::parse($mac)->vendor() ?: $endpoint->vendor;
            $endpoint->fill([
                'device_id' => $place['device_id'],
                'port_id' => $place['port_id'],
                'vlan' => $place['vlan'],
                'indirect' => $place['indirect'],
                'ip_address' => $ip,
                'vendor' => $vendor ?: null,
                'hostname' => $scan->hostname ?? $endpoint->hostname,
                'netbios_name' => $scan->netbios_name ?? $endpoint->netbios_name,
                'ttl' => $scan->ttl ?? $endpoint->ttl,
                'open_ports' => $scan->open_ports ?? $endpoint->open_ports,
                'http_title' => $scan->http_title ?? $endpoint->http_title,
                'last_seen' => $now,
            ]);

            $classification = $this->classifier->classify(new Evidence(
                mac: $mac,
                vendor: $endpoint->vendor,
                hostname: $endpoint->hostname,
                ttl: $endpoint->ttl,
                openPorts: (array) ($endpoint->open_ports ?? []),
                httpTitle: $endpoint->http_title,
                httpServer: $scan->http_server ?? null,
                snmpSysDescr: $scan->sys_descr ?? null,
                lldpPlatform: $place['indirect'] ? null : ($platforms[$place['port_id']] ?? null),
                netbiosName: $endpoint->netbios_name,
            ));
            $endpoint->device_type = $classification->type->value;
            $endpoint->type_confidence = $classification->confidence;
            $endpoint->type_reasons = $classification->reasons;
            $endpoint->brand = $classification->brand;
            $endpoint->save();

            if ($isNew) {
                $stats['new']++;
                if (! $baseline) {
                    $issues[] = new Issue(
                        type: 'endpoint_new',
                        severity: 'info',
                        title: sprintf('New device on the network: %s on port %s', $this->label($endpoint, $mac), $this->portName($place['port_id'])),
                        key: $mac,
                        deviceId: $place['device_id'],
                        portId: $place['port_id'],
                        details: ['mac' => $mac, 'ip' => $ip, 'type' => $classification->type->value, 'vendor' => $endpoint->vendor],
                    );
                }
            }
        }

        // forget devices that have not been seen for a long time, and addresses now known to belong to monitored devices
        $stats['removed'] = AhuvaEndpoint::query()
            ->where('last_seen', '<', $now->copy()->subDays($this->settings->endpointRetentionDays()))
            ->delete();
        foreach (array_chunk(array_keys($infraMacs), 500) as $chunk) {
            $stats['removed'] += AhuvaEndpoint::query()->whereIn('mac_address', $chunk)->delete();
        }

        $stats['issues'] = $issues;

        return $stats;
    }

    /**
     * Interface MAC addresses of monitored devices: these are network devices, not end devices.
     *
     * @return array<string, int> mac => device_id
     */
    public function infrastructureMacs(): array
    {
        $macs = [];
        foreach (DB::table('ports')->whereNotNull('ifPhysAddress')->where('ifPhysAddress', '!=', '')->select(['device_id', 'ifPhysAddress'])->cursor() as $row) {
            $mac = $this->normalize($row->ifPhysAddress);
            if ($mac !== null) {
                $macs[$mac] = (int) $row->device_id;
            }
        }

        // bridge addresses (known right after discovery, before ports are polled)
        foreach (DB::table('stp')->whereNotNull('bridgeAddress')->select(['device_id', 'bridgeAddress'])->cursor() as $row) {
            $mac = $this->normalize($row->bridgeAddress);
            if ($mac !== null) {
                $macs[$mac] ??= (int) $row->device_id;
            }
        }

        // management addresses of monitored devices as seen in ARP tables
        $deviceIps = [];
        foreach (DB::table('devices')->whereNotNull('ip')->select(['device_id', 'ip'])->cursor() as $row) {
            $ip = $row->ip ? @inet_ntop($row->ip) : false;
            if ($ip) {
                $deviceIps[$ip] = (int) $row->device_id;
            }
        }
        if ($deviceIps !== []) {
            foreach (DB::table('ipv4_mac')->whereIn('ipv4_address', array_keys($deviceIps))->select(['ipv4_address', 'mac_address'])->cursor() as $row) {
                $mac = $this->normalize($row->mac_address);
                if ($mac !== null) {
                    $macs[$mac] ??= $deviceIps[$row->ipv4_address];
                }
            }
        }

        return $macs;
    }

    /**
     * Ports that connect to another monitored device (LLDP/CDP) or are link aggregations.
     *
     * @return array<int, bool>
     */
    public function uplinkPorts(): array
    {
        $ports = DB::table('links')->where('active', 1)->whereNotNull('remote_device_id')->where('remote_device_id', '>', 0)
            ->pluck('local_port_id')->filter()->mapWithKeys(fn ($id) => [(int) $id => true])->all();

        foreach (DB::table('ports')->whereIn('ifType', ['ieee8023adLag', 'propMultiplexor'])->pluck('port_id') as $id) {
            $ports[(int) $id] = true;
        }

        // members of an aggregation that is an uplink
        foreach (DB::table('ports_stack')->whereNotNull('low_port_id')->whereNotNull('high_port_id')->select(['low_port_id', 'high_port_id'])->get() as $stack) {
            if (isset($ports[(int) $stack->high_port_id])) {
                $ports[(int) $stack->low_port_id] = true;
            }
        }

        return $ports;
    }

    /**
     * @return array<string, string> mac => ip
     */
    private function ipsByMac(): array
    {
        $ips = [];
        foreach (DB::table('ipv4_mac')->select(['mac_address', 'ipv4_address'])->orderBy('id')->cursor() as $row) {
            $mac = $this->normalize($row->mac_address);
            if ($mac !== null && $row->ipv4_address && $row->ipv4_address !== '0.0.0.0') {
                $ips[$mac] = $row->ipv4_address;
            }
        }

        return $ips;
    }

    /**
     * LLDP/CDP platform of an unmonitored neighbour, per local port (IP phones and access points announce themselves).
     *
     * @return array<int, string>
     */
    private function lldpPlatformsByPort(): array
    {
        return DB::table('links')->where('active', 1)
            ->where(fn ($q) => $q->whereNull('remote_device_id')->orWhere('remote_device_id', 0))
            ->whereNotNull('remote_platform')
            ->pluck('remote_platform', 'local_port_id')
            ->mapWithKeys(fn ($platform, $port) => [(int) $port => (string) $platform])
            ->all();
    }

    /**
     * @return array{mac: array<string, AhuvaDiscoveredHost>, ip: array<string, AhuvaDiscoveredHost>}
     */
    private function scanDataByMacAndIp(): array
    {
        $byMac = [];
        $byIp = [];
        foreach (AhuvaDiscoveredHost::query()->whereNotNull('last_scanned_at')->get() as $host) {
            if ($host->mac_address) {
                $byMac[$host->mac_address] = $host;
            }
            if ($host->ip_address) {
                $byIp[$host->ip_address] = $host;
            }
        }

        return ['mac' => $byMac, 'ip' => $byIp];
    }

    private function label(AhuvaEndpoint $endpoint, string $mac): string
    {
        $name = $endpoint->hostname ?: $endpoint->netbios_name ?: $endpoint->ip_address ?: implode(':', str_split($mac, 2));
        $what = $endpoint->brand ? "$endpoint->brand " : '';

        return trim($what . $name);
    }

    private function portName(?int $portId): string
    {
        if (! $portId) {
            return '?';
        }

        $port = DB::table('ports')->leftJoin('devices', 'devices.device_id', '=', 'ports.device_id')
            ->where('port_id', $portId)->first(['ports.ifName', 'ports.ifDescr', 'devices.sysName', 'devices.hostname']);

        return $port ? ($port->ifName ?: $port->ifDescr) . ' on ' . ($port->sysName ?: $port->hostname) : (string) $portId;
    }

    public function normalize(?string $mac): ?string
    {
        $hex = strtolower((string) preg_replace('/[^0-9a-fA-F]/', '', (string) $mac));

        return strlen($hex) === 12 && $hex !== '000000000000' && $hex !== 'ffffffffffff' ? $hex : null;
    }

    /**
     * Multicast, broadcast and protocol MAC addresses are not devices.
     */
    private function isSpecial(string $mac): bool
    {
        return (hexdec($mac[1]) & 0x1) === 0x1 // multicast bit
            || str_starts_with($mac, '0180c2') // bridge protocols
            || str_starts_with($mac, '00005e'); // VRRP/HSRP style virtual router MACs
    }
}
