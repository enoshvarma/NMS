<?php

/**
 * AhuvaHealth.php
 *
 * lnms ahuva:health: refresh end devices from the MAC tables and look for loops, storms, spanning tree problems and topology changes.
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
use App\Services\Ahuva\Discovery\DiscoveryService;
use App\Services\Ahuva\Discovery\EndpointInventory;
use App\Services\Ahuva\Health\NetworkHealthMonitor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AhuvaHealth extends LnmsCommand
{
    protected $name = 'ahuva:health';

    public function handle(EndpointInventory $inventory, NetworkHealthMonitor $monitor, DiscoveryService $discovery): int
    {
        $lock = Cache::lock('ahuva-health', 600);
        if (! $lock->get()) {
            $this->warn(__('commands.ahuva:health.running'));

            return 0;
        }

        try {
            // brands need the MAC vendor list: fill it from the bundled copy when the download has not happened
            if (! Cache::has('ahuva-ouis-checked')) {
                if (DB::table('vendor_ouis')->count() < AhuvaImportOuis::FILLED) {
                    AhuvaImportOuis::import();
                }
                Cache::put('ahuva-ouis-checked', true, now()->addDay());
            }

            $endpoints = $inventory->refresh();
            $this->line(__('commands.ahuva:health.endpoints', array_map('strval', array_diff_key($endpoints, ['issues' => true]))));

            $found = $discovery->collectPassive();
            $this->line(__('commands.ahuva:health.discovered', ['count' => $found]));

            $new = $monitor->run($endpoints['issues']);
            foreach ($new as $detector => $count) {
                if ($count > 0) {
                    $this->warn(__('commands.ahuva:health.issues', ['count' => $count, 'detector' => $detector]));
                }
            }
            Cache::forever('ahuva-health-last-run', now()->toIso8601String());
            $this->info(__('commands.ahuva:health.done', ['count' => array_sum($new)]));

            return 0;
        } finally {
            $lock->release();
        }
    }
}
