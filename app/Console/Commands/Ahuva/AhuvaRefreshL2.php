<?php

/**
 * AhuvaRefreshL2.php
 *
 * lnms ahuva:refresh-l2: re-read MAC address, ARP and LLDP/CDP tables from network devices more often than full discovery, so topology and end devices stay current. Read only.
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

namespace App\Console\Commands\Ahuva;

use App\Console\LnmsCommand;
use App\Models\Device;
use App\Services\Ahuva\AhuvaSettings;
use LibreNMS\Enum\PollingMethodType;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Process\Process;

class AhuvaRefreshL2 extends LnmsCommand
{
    /** Two devices at a time, so the refresh never loads the network or the server much. */
    private const int CONCURRENCY = 2;

    protected $name = 'ahuva:refresh-l2';

    public function __construct()
    {
        parent::__construct();
        $this->addOption('schedule', null, InputOption::VALUE_NONE);
    }

    public function handle(AhuvaSettings $settings): int
    {
        $minutes = $settings->l2RefreshMinutes();
        if ($this->option('schedule')) {
            $last = (int) Cache::get('ahuva-l2-refresh-last', 0);
            if ($minutes === 0 || time() - $last < $minutes * 60 - 30) {
                return 0; // not due
            }
        }

        $lock = Cache::lock('ahuva-l2-refresh', 3600);
        if (! $lock->get()) {
            $this->warn(__('commands.ahuva:refresh-l2.running'));

            return 0;
        }

        try {
            Cache::forever('ahuva-l2-refresh-last', time());
            $devices = Device::query()
                ->where('disabled', 0)
                ->where('status', 1)
                ->whereHas('pollingMethods', fn ($q) => $q->where('method_type', PollingMethodType::Snmp)->where('enabled', true))
                ->whereIn('type', ['network', 'firewall', 'wireless'])
                ->pluck('device_id')
                ->all();

            $this->line(__('commands.ahuva:refresh-l2.start', ['count' => count($devices)]));
            $running = [];
            $failed = 0;
            while ($devices !== [] || $running !== []) {
                while ($devices !== [] && count($running) < self::CONCURRENCY) {
                    $id = array_shift($devices);
                    $process = new Process([base_path('lnms'), 'device:discover', (string) $id, '-m', 'fdb-table', '-m', 'arp-table', '-m', 'discovery-protocols', '-q']);
                    $process->setTimeout(600);
                    $process->start();
                    $running[$id] = $process;
                }
                foreach ($running as $id => $process) {
                    if (! $process->isRunning()) {
                        if (! $process->isSuccessful()) {
                            $failed++;
                        }
                        unset($running[$id]);
                    }
                }
                usleep(200000);
            }

            $this->info(__('commands.ahuva:refresh-l2.done', ['failed' => $failed]));

            return 0;
        } finally {
            $lock->release();
        }
    }
}
