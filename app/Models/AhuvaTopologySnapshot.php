<?php

/**
 * AhuvaTopologySnapshot.php
 *
 * A saved copy of the network topology, used for history and change detection.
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

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AhuvaTopologySnapshot extends Model
{
    protected $table = 'ahuva_topology_snapshots';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'graph' => 'array',
            'taken_at' => 'datetime',
        ];
    }
}
