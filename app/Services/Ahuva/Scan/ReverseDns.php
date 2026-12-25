<?php

/**
 * ReverseDns.php
 *
 * Looks up host names for many addresses at once with the system resolver
 * (so /etc/hosts and the site's DNS server are used), a few lookups at a time
 * and with a short timeout each, so a slow DNS server cannot stall a scan.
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

use LibreNMS\Util\Binaries;
use Symfony\Component\Process\Process;

class ReverseDns
{
    public function __construct(
        private readonly int $concurrency = 16,
        private readonly int $timeoutSeconds = 3,
    ) {
    }

    /**
     * @param  string[]  $ips
     * @return array<string, string> ip => host name
     */
    public function lookup(array $ips): array
    {
        $getent = app(Binaries::class)->find('getent');
        if ($getent === null) {
            return [];
        }

        $names = [];
        $running = [];
        $queue = array_values($ips);
        while ($queue !== [] || $running !== []) {
            while ($queue !== [] && count($running) < $this->concurrency) {
                $ip = array_shift($queue);
                $process = new Process([$getent, 'hosts', $ip]);
                $process->setTimeout($this->timeoutSeconds);
                $process->start();
                $running[$ip] = [$process, microtime(true)];
            }

            foreach ($running as $ip => [$process, $started]) {
                if (! $process->isRunning()) {
                    // "10.0.0.5   printer.office.local printer"
                    $parts = preg_split('/\s+/', trim($process->getOutput())) ?: [];
                    if (isset($parts[1]) && $parts[1] !== $ip) {
                        $names[$ip] = rtrim($parts[1], '.');
                    }
                    unset($running[$ip]);
                } elseif (microtime(true) - $started > $this->timeoutSeconds) {
                    $process->stop(0);
                    unset($running[$ip]);
                }
            }
            usleep(10000);
        }

        return $names;
    }
}
