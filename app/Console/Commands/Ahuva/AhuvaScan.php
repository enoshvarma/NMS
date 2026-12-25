<?php

/**
 * AhuvaScan.php
 *
 * lnms ahuva:scan: safe scan of the allowed networks to find devices and recommend which to add.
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
use App\Models\AhuvaScanRun;
use App\Services\Ahuva\AhuvaSettings;
use App\Services\Ahuva\Discovery\DiscoveryService;
use Illuminate\Support\Facades\Cache;
use LibreNMS\Util\IP;
use Symfony\Component\Console\Input\InputOption;

class AhuvaScan extends LnmsCommand
{
    protected $name = 'ahuva:scan';

    public function __construct()
    {
        parent::__construct();
        $this->addOption('networks', null, InputOption::VALUE_REQUIRED);
        $this->addOption('run', null, InputOption::VALUE_REQUIRED);
        $this->addOption('schedule', null, InputOption::VALUE_NONE);
    }

    public function handle(DiscoveryService $discovery, AhuvaSettings $settings): int
    {
        $runId = $this->option('run');
        if ($this->option('schedule')) {
            // a scan started from the web page whose background process did not start
            $queued = AhuvaScanRun::query()->where('status', 'queued')->where('created_at', '<', now()->subMinute())->oldest('id')->value('id');
            if ($queued !== null) {
                $runId = $queued;
            } else {
                $hours = $settings->scanIntervalHours();
                $last = AhuvaScanRun::query()->latest('started_at')->value('started_at');
                if (! $settings->discoveryEnabled() || $hours === 0 || $settings->networks() === []
                    || ($last !== null && now()->subHours($hours)->lt($last))) {
                    return 0; // not due
                }
            }
        }

        $lock = Cache::lock('ahuva-network-scan', 6 * 3600);
        if (! $lock->get()) {
            $this->warn(__('commands.ahuva:scan.running'));
            if ($runId) {
                AhuvaScanRun::whereKey($runId)->update(['status' => 'failed', 'finished_at' => now(), 'message' => __('commands.ahuva:scan.running')]);
            }

            return 1;
        }

        try {
            $networks = null;
            if ($this->option('networks')) {
                $networks = [];
                foreach ($this->commaSeparatedOption('networks') as $network) {
                    try {
                        $networks[] = IP::parse($network);
                    } catch (\Throwable) {
                        $this->error(__('commands.ahuva:scan.invalid', ['network' => $network]));

                        return 1;
                    }
                }
            }

            $run = $runId
                ? AhuvaScanRun::findOrFail($runId)
                : AhuvaScanRun::create(['status' => 'running', 'trigger' => $this->option('schedule') ? 'schedule' : 'cli', 'started_at' => now()]);
            $run->update(['status' => 'running', 'started_at' => $run->started_at ?? now()]);

            $this->info(__('commands.ahuva:scan.start'));
            $discovery->collectPassive();
            $discovery->scan($run, $networks);
            $run->refresh();

            if ($run->status === 'failed') {
                $this->error((string) $run->message);

                return 1;
            }

            $this->info(__('commands.ahuva:scan.done', [
                'scanned' => $run->scanned,
                'alive' => $run->alive,
                'snmp' => $run->snmp,
                'new' => $run->new_hosts,
            ]));

            return 0;
        } catch (\Throwable $e) {
            if (isset($run)) {
                $run->update(['status' => 'failed', 'finished_at' => now(), 'message' => mb_substr($e->getMessage(), 0, 255)]);
            }
            report($e);
            $this->error($e->getMessage());

            return 1;
        } finally {
            $lock->release();
        }
    }
}
