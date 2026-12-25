<?php

/**
 * AhuvaDiscoveredHost.php
 *
 * A host found by Ahuva NMS discovery (network scan, ARP or LLDP/CDP) with its recommendation.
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

class AhuvaDiscoveredHost extends Model
{
    protected $table = 'ahuva_discovered_hosts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type_reasons' => 'array',
            'open_ports' => 'array',
            'ping_alive' => 'boolean',
            'first_seen' => 'datetime',
            'last_seen' => 'datetime',
            'last_scanned_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id', 'device_id');
    }

    public function type(): DeviceType
    {
        return DeviceType::tryFrom((string) $this->device_type) ?? DeviceType::Unknown;
    }

    /**
     * @return string[]
     */
    public function sourceList(): array
    {
        return array_values(array_filter(explode(',', (string) $this->sources)));
    }

    public function addSource(string $source): void
    {
        $sources = $this->sourceList();
        if (! in_array($source, $sources, true)) {
            $sources[] = $source;
            sort($sources);
            $this->sources = implode(',', $sources);
        }
    }
}
