<?php

/**
 * AhuvaEndpoint.php
 *
 * An end device (PC, phone, printer, camera, ...) seen in a switch MAC address table.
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

use App\Services\Ahuva\Fingerprint\DeviceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AhuvaEndpoint extends Model
{
    protected $table = 'ahuva_endpoints';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type_reasons' => 'array',
            'open_ports' => 'array',
            'first_seen' => 'datetime',
            'last_seen' => 'datetime',
            'last_moved_at' => 'datetime',
        ];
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
    public function monitoredDevice(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'monitored_device_id', 'device_id');
    }

    public function type(): DeviceType
    {
        return DeviceType::tryFrom((string) $this->device_type) ?? DeviceType::Unknown;
    }

    /**
     * aa:bb:cc:dd:ee:ff
     */
    public function readableMac(): string
    {
        return implode(':', str_split((string) $this->mac_address, 2));
    }
}
