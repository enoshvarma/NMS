<?php

/**
 * AhuvaNetworkIssue.php
 *
 * A network health problem found by Ahuva NMS: loop, broadcast storm, STP instability, MAC flapping, unmanaged switch or topology change.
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

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AhuvaNetworkIssue extends Model
{
    protected $table = 'ahuva_network_issues';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'first_seen' => 'datetime',
            'last_seen' => 'datetime',
            'resolved_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    protected function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id', 'device_id');
    }

    /**
     * @return BelongsTo<Port, $this>
     */
    public function port(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'port_id', 'port_id');
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function remoteDevice(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'remote_device_id', 'device_id');
    }

    /**
     * @return BelongsTo<Port, $this>
     */
    public function remotePort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'remote_port_id', 'port_id');
    }
}
