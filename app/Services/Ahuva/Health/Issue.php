<?php

/**
 * Issue.php
 *
 * One network health problem as seen by a detector.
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

namespace App\Services\Ahuva\Health;

final readonly class Issue
{
    public string $fingerprint;

    /**
     * @param  string  $type  see IssueRecorder::EVENT_TYPES
     * @param  string  $severity  critical, warning or info
     * @param  string  $key  identifies this problem among others of its type
     */
    public function __construct(
        public string $type,
        public string $severity,
        public string $title,
        string $key,
        public ?int $deviceId = null,
        public ?int $portId = null,
        public ?int $remoteDeviceId = null,
        public ?int $remotePortId = null,
        public array $details = [],
    ) {
        $this->fingerprint = mb_substr($type . ':' . $key, 0, 191);
    }
}
