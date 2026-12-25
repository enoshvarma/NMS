<?php

/**
 * Evidence.php
 *
 * Everything Ahuva NMS knows about one host that can help tell what kind of
 * device it is. Every field is optional: the classifier works with whatever
 * was collected passively (MAC tables, ARP, LLDP) or by a safe scan.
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

namespace App\Services\Ahuva\Fingerprint;

final readonly class Evidence
{
    /**
     * @param  int[]  $openPorts  TCP ports that accepted a connection
     */
    public function __construct(
        public ?string $mac = null,
        public ?string $vendor = null,
        public ?string $hostname = null,
        public ?int $ttl = null,
        public array $openPorts = [],
        public ?string $httpTitle = null,
        public ?string $httpServer = null,
        public ?string $snmpSysDescr = null,
        public ?string $snmpSysObjectId = null,
        public ?string $lldpPlatform = null,
        public ?string $netbiosName = null,
        public ?string $monitoredType = null,
        public ?string $monitoredOs = null,
    ) {
    }

    /**
     * Normalised 12 digit lower case hex MAC, or null.
     */
    public function macHex(): ?string
    {
        if ($this->mac === null) {
            return null;
        }

        $hex = strtolower((string) preg_replace('/[^0-9a-fA-F]/', '', $this->mac));

        return strlen($hex) === 12 ? $hex : null;
    }

    /**
     * Locally administered MACs (second bit of the first octet) are used by
     * phones and laptops for Wi-Fi privacy, and by virtual machines.
     */
    public function isRandomizedMac(): bool
    {
        $hex = $this->macHex();

        return $hex !== null && (hexdec($hex[1]) & 0x2) === 0x2;
    }
}
