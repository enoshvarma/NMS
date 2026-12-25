<?php

/**
 * StateStore.php
 *
 * Small persistent key/value store for the Ahuva NMS detectors, e.g. the
 * previous STP topology change counters, so changes between runs are found.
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

namespace App\Services\Ahuva;

use Illuminate\Support\Facades\DB;

class StateStore
{
    public function get(string $key, mixed $default = null): mixed
    {
        $value = DB::table('ahuva_state')->where('key', $key)->value('value');

        return $value === null ? $default : json_decode((string) $value, true);
    }

    public function put(string $key, mixed $value): void
    {
        DB::table('ahuva_state')->updateOrInsert(
            ['key' => $key],
            ['value' => json_encode($value), 'updated_at' => now()],
        );
    }
}
