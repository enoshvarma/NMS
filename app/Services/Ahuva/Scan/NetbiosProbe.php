<?php

/**
 * NetbiosProbe.php
 *
 * Asks hosts for their NetBIOS name (one UDP packet to port 137, the same
 * "node status" query Windows computers send each other). Windows PCs and
 * many NAS boxes answer with their computer name, which makes the end device
 * list much easier to read. Read only, one packet per host.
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

namespace App\Services\Ahuva\Scan;

class NetbiosProbe
{
    public function __construct(
        private readonly int $timeoutMs = 800,
    ) {
    }

    /**
     * @param  string[]  $ips  IPv4 addresses
     * @return array<string, string> ip => computer name
     */
    public function names(array $ips): array
    {
        $sockets = [];
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                continue;
            }
            $socket = @stream_socket_client("udp://$ip:137", $errno, $errstr, 1);
            if ($socket === false) {
                continue;
            }
            stream_set_blocking($socket, false);
            @fwrite($socket, self::request(random_int(1, 0xFFFF)));
            $sockets[$ip] = $socket;
        }

        $names = [];
        $deadline = microtime(true) + $this->timeoutMs / 1000;
        while ($sockets !== [] && microtime(true) < $deadline) {
            $read = array_values($sockets);
            $write = null;
            $except = null;
            if (@stream_select($read, $write, $except, 0, 100000) > 0) {
                foreach ($sockets as $ip => $socket) {
                    if (in_array($socket, $read, true)) {
                        $data = @fread($socket, 2048);
                        $name = is_string($data) ? self::parse($data) : null;
                        if ($name !== null) {
                            $names[$ip] = $name;
                        }
                        @fclose($socket);
                        unset($sockets[$ip]);
                    }
                }
            }
        }

        foreach ($sockets as $socket) {
            @fclose($socket);
        }

        return $names;
    }

    /**
     * NBSTAT query for the wildcard name "*".
     */
    public static function request(int $transactionId): string
    {
        $encoded = 'CK' . str_repeat('AA', 15); // "*" followed by 15 NUL bytes, first level encoded

        return pack('nnnnnn', $transactionId, 0x0000, 1, 0, 0, 0)
            . chr(32) . $encoded . chr(0)
            . pack('nn', 0x0021, 0x0001);
    }

    /**
     * The unique workstation name (suffix 0x00) from an NBSTAT response.
     */
    public static function parse(string $data): ?string
    {
        // 12 byte header, 34 byte name, type, class, ttl, rdlength
        $offset = 12 + 34 + 2 + 2 + 4 + 2;
        if (strlen($data) < $offset + 1) {
            return null;
        }

        $count = ord($data[$offset]);
        $offset++;
        for ($i = 0; $i < $count && strlen($data) >= $offset + 18; $i++, $offset += 18) {
            $name = rtrim(substr($data, $offset, 15));
            $suffix = ord($data[$offset + 15]);
            $flags = unpack('n', substr($data, $offset + 16, 2))[1];
            $isGroup = ($flags & 0x8000) === 0x8000;
            if ($suffix === 0x00 && ! $isGroup && $name !== '' && preg_match('/^[\x20-\x7E]+$/', $name)) {
                return $name;
            }
        }

        return null;
    }
}
