<?php

/**
 * Names.php
 *
 * Friendly device names for Ahuva NMS pages and messages.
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

use App\Models\Device;
use Illuminate\Support\Facades\DB;

class Names
{
    /** @var array<int, string> */
    private static array $cache = [];

    /**
     * A custom display name if one was set, otherwise the system name, otherwise the host name.
     * Devices added by IP address then show as "core-sw" instead of "10.0.0.1".
     */
    public static function device(?Device $device): ?string
    {
        if ($device === null) {
            return null;
        }

        return self::pick($device->display, $device->hostname, $device->sysName);
    }

    public static function deviceById(int $deviceId): string
    {
        if (! isset(self::$cache[$deviceId])) {
            $row = DB::table('devices')->where('device_id', $deviceId)->first(['display', 'hostname', 'sysName']);
            self::$cache[$deviceId] = $row ? self::pick($row->display, $row->hostname, $row->sysName) : "device $deviceId";
        }

        return self::$cache[$deviceId];
    }

    public static function pick(?string $display, ?string $hostname, ?string $sysName): string
    {
        $display = trim((string) $display);
        $hostname = trim((string) $hostname);
        $sysName = trim((string) $sysName);

        if ($display !== '' && $display !== $hostname && ! str_contains($display, '{{')) {
            return $display;
        }

        return $sysName !== '' ? $sysName : ($hostname !== '' ? $hostname : $display);
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
