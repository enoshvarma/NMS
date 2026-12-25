<?php

/**
 * AhuvaSettings.php
 *
 * All Ahuva NMS discovery and network health settings with their safe
 * defaults, read from the normal settings store (Settings page or
 * `lnms config:set`).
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

namespace App\Services\Ahuva;

use App\Facades\LibrenmsConfig;
use LibreNMS\Util\IP;

class AhuvaSettings
{
    /**
     * Networks the scanner may probe (CIDR). Nothing outside these is ever scanned.
     *
     * @return IP[]
     */
    public function networks(): array
    {
        return $this->parseNetworks((array) LibrenmsConfig::get('ahuva.discovery.networks', []));
    }

    /**
     * @return IP[]
     */
    public function excluded(): array
    {
        return $this->parseNetworks((array) LibrenmsConfig::get('ahuva.discovery.exclude', []));
    }

    public function discoveryEnabled(): bool
    {
        return (bool) LibrenmsConfig::get('ahuva.discovery.enabled', true);
    }

    /** Hours between automatic scans, 0 = only when "Scan now" is pressed. */
    public function scanIntervalHours(): int
    {
        return max(0, (int) LibrenmsConfig::get('ahuva.discovery.scan_interval', 6));
    }

    public function tcpProbes(): bool
    {
        return (bool) LibrenmsConfig::get('ahuva.discovery.tcp_probes', true);
    }

    /** Milliseconds between ping packets: 20 ms = 50 packets per second. */
    public function pingIntervalMs(): int
    {
        return max(10, (int) LibrenmsConfig::get('ahuva.discovery.ping_interval', 20));
    }

    public function concurrency(): int
    {
        return min(128, max(1, (int) LibrenmsConfig::get('ahuva.discovery.concurrency', 16)));
    }

    /** Largest number of addresses one scan may probe. */
    public function maxHosts(): int
    {
        return min(65536, max(1, (int) LibrenmsConfig::get('ahuva.discovery.max_hosts', 4096)));
    }

    public function autoAdd(): bool
    {
        return (bool) LibrenmsConfig::get('ahuva.discovery.auto_add', false);
    }

    /** Minutes between refreshes of MAC/ARP/LLDP tables on switches, 0 = only normal discovery. */
    public function l2RefreshMinutes(): int
    {
        return max(0, (int) LibrenmsConfig::get('ahuva.l2_refresh', 15));
    }

    public function stpChangeThreshold(): int
    {
        return max(1, (int) LibrenmsConfig::get('ahuva.health.stp_changes', 10));
    }

    public function broadcastPps(): int
    {
        return max(10, (int) LibrenmsConfig::get('ahuva.health.broadcast_pps', 1000));
    }

    public function multicastPps(): int
    {
        return max(10, (int) LibrenmsConfig::get('ahuva.health.multicast_pps', 5000));
    }

    /** MAC addresses on one access port before it is reported as a possible unmanaged switch. */
    public function unmanagedSwitchMacs(): int
    {
        return max(2, (int) LibrenmsConfig::get('ahuva.health.unmanaged_macs', 4));
    }

    /** End devices not seen for this many days are removed. */
    public function endpointRetentionDays(): int
    {
        return max(1, (int) LibrenmsConfig::get('ahuva.endpoint_retention', 30));
    }

    /**
     * @return IP[]
     */
    private function parseNetworks(array $values): array
    {
        $networks = [];
        foreach ($values as $value) {
            foreach (preg_split('/[\s,]+/', (string) $value) ?: [] as $part) {
                if ($part === '') {
                    continue;
                }
                try {
                    $networks[] = IP::parse($part);
                } catch (\Throwable) {
                    // ignore invalid entries, the settings page validates input
                }
            }
        }

        return $networks;
    }
}
