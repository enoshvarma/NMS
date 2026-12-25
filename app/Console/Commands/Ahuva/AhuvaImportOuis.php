<?php

/**
 * AhuvaImportOuis.php
 *
 * lnms ahuva:import-ouis: load the bundled MAC vendor list so device brands
 * are known without internet access and right after installation.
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
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Input\InputOption;

class AhuvaImportOuis extends LnmsCommand
{
    /** With at least this many vendors the table is considered filled by the regular download. */
    public const int FILLED = 10000;

    protected $name = 'ahuva:import-ouis';

    public function __construct()
    {
        parent::__construct();
        $this->addOption('force', 'f', InputOption::VALUE_NONE);
    }

    public function handle(): int
    {
        $existing = DB::table('vendor_ouis')->count();
        if ($existing >= self::FILLED && ! $this->option('force')) {
            $this->line(__('commands.ahuva:import-ouis.filled', ['count' => $existing]));

            return 0;
        }

        $count = self::import();
        $this->info(__('commands.ahuva:import-ouis.done', ['count' => $count]));

        return $count > 0 ? 0 : 1;
    }

    /**
     * Add the bundled vendors that are missing; vendors already present (from the download) are kept.
     *
     * @return int vendors added
     */
    public static function import(): int
    {
        $file = resource_path('data/ahuva/oui.tsv.gz');
        if (! is_readable($file)) {
            return 0;
        }

        $lines = gzfile($file) ?: [];
        $rows = [];
        $added = 0;
        foreach ($lines as $line) {
            $parts = explode("\t", rtrim($line, "\r\n"), 2);
            if (count($parts) === 2 && preg_match('/^[0-9a-f]{6}$/', $parts[0])) {
                $rows[] = ['oui' => $parts[0], 'vendor' => mb_substr(trim($parts[1]), 0, 255)];
            }
            if (count($rows) >= 1000) {
                $added += DB::table('vendor_ouis')->insertOrIgnore($rows);
                $rows = [];
            }
        }
        if ($rows !== []) {
            $added += DB::table('vendor_ouis')->insertOrIgnore($rows);
        }

        return $added;
    }
}
