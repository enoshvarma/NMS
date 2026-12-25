<?php

/**
 * AhuvaTopologySnapshot.php
 *
 * lnms ahuva:topology-snapshot: save the current topology for history and change comparison.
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
use App\Services\Ahuva\Topology\SnapshotService;
use Symfony\Component\Console\Input\InputOption;

class AhuvaTopologySnapshot extends LnmsCommand
{
    protected $name = 'ahuva:topology-snapshot';

    public function __construct()
    {
        parent::__construct();
        $this->addOption('force', 'f', InputOption::VALUE_NONE);
    }

    public function handle(SnapshotService $snapshots): int
    {
        $snapshot = $snapshots->take((bool) $this->option('force'));

        $this->info($snapshot
            ? __('commands.ahuva:topology-snapshot.saved', ['nodes' => $snapshot->node_count, 'links' => $snapshot->edge_count])
            : __('commands.ahuva:topology-snapshot.unchanged'));

        return 0;
    }
}
