<?php

/**
 * TcpProbe.php
 *
 * Checks which of a short list of well known TCP ports accept a connection.
 * Each check only opens and immediately closes a connection: no data is sent,
 * nothing is logged in to and nothing is changed on the device. A small number
 * of connections run at once and each waits at most $timeoutMs.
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

class TcpProbe
{
    /** Ports that identify common device types (see DeviceClassifier). */
    public const array DEFAULT_PORTS = [22, 23, 80, 139, 443, 445, 515, 548, 554, 631, 3389, 4370, 5000, 5060, 8000, 8080, 8291, 9100, 37777, 62078];

    public function __construct(
        private readonly int $timeoutMs = 700,
        private readonly int $concurrency = 32,
    ) {
    }

    /**
     * @param  string[]  $ips
     * @param  int[]  $ports
     * @return array<string, int[]> ip => open ports
     */
    public function scan(array $ips, array $ports = self::DEFAULT_PORTS): array
    {
        $jobs = [];
        foreach ($ips as $ip) {
            foreach ($ports as $port) {
                $jobs[] = [$ip, (int) $port];
            }
        }

        $open = array_fill_keys($ips, []);
        $pending = [];
        while ($jobs !== [] || $pending !== []) {
            while ($jobs !== [] && count($pending) < $this->concurrency) {
                [$ip, $port] = array_shift($jobs);
                $address = (str_contains($ip, ':') ? "tcp://[$ip]" : "tcp://$ip") . ":$port";
                $socket = @stream_socket_client($address, $errno, $errstr, 0, STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT);
                if ($socket === false) {
                    continue;
                }
                stream_set_blocking($socket, false);
                $pending[] = ['socket' => $socket, 'ip' => $ip, 'port' => $port, 'start' => microtime(true)];
            }

            if ($pending === []) {
                break;
            }

            $write = array_column($pending, 'socket');
            $read = null;
            $except = null;
            @stream_select($read, $write, $except, 0, 50000);

            foreach ($pending as $key => $job) {
                $socket = $job['socket'];
                $timedOut = (microtime(true) - $job['start']) * 1000 > $this->timeoutMs;
                $writable = in_array($socket, $write ?: [], true);
                if ($writable) {
                    // a writable socket is connected only if it has a peer (refused connections are writable too)
                    if (@stream_socket_get_name($socket, true) !== false) {
                        $open[$job['ip']][] = $job['port'];
                    }
                }
                if ($writable || $timedOut) {
                    @fclose($socket);
                    unset($pending[$key]);
                }
            }
        }

        foreach ($open as $ip => $list) {
            sort($list);
            $open[$ip] = array_values(array_unique($list));
        }

        return $open;
    }
}
