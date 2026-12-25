<?php

/**
 * PingSweep.php
 *
 * Rate limited ICMP sweep for discovery. fping sends one packet every
 * $intervalMs milliseconds (20 ms = 50 packets per second by default), so a
 * scan never floods a live network. The IP TTL of the hosts that answer is
 * then read with a single ping each, because it helps identify the device.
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

class PingSweep
{
    public function __construct(
        private readonly int $intervalMs = 20,
        private readonly int $timeoutMs = 500,
        private readonly int $retries = 1,
    ) {
    }

    /**
     * @param  string[]  $ips
     * @return array<string, bool> ip => answered
     */
    public function sweep(array $ips): array
    {
        $result = array_fill_keys($ips, false);
        if ($ips === []) {
            return $result;
        }

        $fping = app(Binaries::class)->path('fping');
        $process = new Process([
            $fping,
            '-i', (string) max(10, $this->intervalMs),
            '-t', (string) max(100, $this->timeoutMs),
            '-r', (string) max(0, $this->retries),
            '-f', '-',
        ]);
        $process->setInput(implode(PHP_EOL, $ips) . PHP_EOL);
        // worst case: every address unreachable after all retries
        $process->setTimeout(30 + count($ips) * (max(10, $this->intervalMs) + max(100, $this->timeoutMs) * (1 + $this->retries)) / 1000);
        $process->run();

        foreach (preg_split('/\R/', $process->getOutput() . "\n" . $process->getErrorOutput()) ?: [] as $line) {
            if (preg_match('/^(\S+) is alive/', trim($line), $m) && array_key_exists($m[1], $result)) {
                $result[$m[1]] = true;
            }
        }

        return $result;
    }

    /**
     * IP TTL of each host from one ping, run a few at a time.
     *
     * @param  string[]  $ips
     * @return array<string, int>
     */
    public function ttls(array $ips, int $concurrency = 16): array
    {
        $ping = app(Binaries::class)->find('ping');
        if ($ping === null || $ips === []) {
            return [];
        }

        $ttls = [];
        $running = [];
        $queue = array_values($ips);
        while ($queue !== [] || $running !== []) {
            while ($queue !== [] && count($running) < $concurrency) {
                $ip = array_shift($queue);
                $process = new Process([$ping, '-n', '-c', '1', '-W', '1', $ip]);
                $process->setTimeout(5);
                $process->start();
                $running[$ip] = $process;
            }

            foreach ($running as $ip => $process) {
                if (! $process->isRunning()) {
                    if (preg_match('/ttl=(\d+)/i', $process->getOutput(), $m)) {
                        $ttls[$ip] = (int) $m[1];
                    }
                    unset($running[$ip]);
                }
            }
            usleep(10000);
        }

        return $ttls;
    }
}
