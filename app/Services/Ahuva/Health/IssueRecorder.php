<?php

/**
 * IssueRecorder.php
 *
 * Keeps the list of active network issues up to date. Each detector run
 * reports the problems it currently sees; new problems are stored and written
 * to the event log (so alert rules and every alert channel can act on them),
 * problems seen again are refreshed, and problems that are gone are marked
 * resolved. Duplicates are avoided with a fingerprint per problem.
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

use App\Models\AhuvaNetworkIssue;
use App\Models\Eventlog;
use LibreNMS\Enum\Severity;

class IssueRecorder
{
    /** Event log type per issue type, used by the Ahuva alert rule templates. */
    public const array EVENT_TYPES = [
        'loop_self' => 'ahuva-loop',
        'loop_redundant' => 'ahuva-loop',
        'mac_flap' => 'ahuva-loop',
        'syslog_loop' => 'ahuva-loop',
        'broadcast_storm' => 'ahuva-storm',
        'multicast_storm' => 'ahuva-storm',
        'stp_changes' => 'ahuva-stp',
        'stp_root_change' => 'ahuva-stp',
        'unmanaged_switch' => 'ahuva-topology',
        'link_lost' => 'ahuva-topology',
        'neighbour_new' => 'ahuva-topology',
        'endpoint_new' => 'ahuva-endpoint',
        'endpoint_moved' => 'ahuva-endpoint',
    ];

    /** Issue types that are events (they happen once) rather than ongoing conditions. */
    public const array EVENT_ONLY = ['stp_root_change', 'neighbour_new', 'endpoint_new', 'endpoint_moved'];

    /**
     * Record the issues one detector sees now and resolve the ones of its types it no longer sees.
     *
     * @param  Issue[]  $issues
     * @param  string[]  $types  issue types this detector is responsible for
     * @return int number of new issues
     */
    public function sync(array $issues, array $types): int
    {
        $now = now();
        $seen = [];
        $new = 0;

        foreach ($issues as $issue) {
            $seen[] = $issue->fingerprint;
            $record = AhuvaNetworkIssue::firstWhere('fingerprint', $issue->fingerprint);

            if ($record === null || $record->resolved_at !== null) {
                $record ??= new AhuvaNetworkIssue(['fingerprint' => $issue->fingerprint]);
                $record->fill([
                    'type' => $issue->type,
                    'severity' => $issue->severity,
                    'device_id' => $issue->deviceId,
                    'port_id' => $issue->portId,
                    'remote_device_id' => $issue->remoteDeviceId,
                    'remote_port_id' => $issue->remotePortId,
                    'title' => mb_substr($issue->title, 0, 255),
                    'details' => $issue->details,
                    'count' => $record->exists ? $record->count + 1 : 1,
                    'first_seen' => $now,
                    'last_seen' => $now,
                    'resolved_at' => in_array($issue->type, self::EVENT_ONLY, true) ? $now : null,
                    'acknowledged_at' => null,
                    'acknowledged_by' => null,
                ]);
                $record->save();
                $new++;

                Eventlog::log(
                    'Ahuva NMS: ' . $issue->title,
                    $issue->deviceId,
                    self::EVENT_TYPES[$issue->type] ?? 'ahuva',
                    match ($issue->severity) {
                        'critical' => Severity::Error,
                        'warning' => Severity::Warning,
                        default => Severity::Notice,
                    },
                    $issue->portId,
                );
            } else {
                $record->fill([
                    'severity' => $issue->severity,
                    'title' => mb_substr($issue->title, 0, 255),
                    'details' => $issue->details,
                    'last_seen' => $now,
                ]);
                $record->save();
            }
        }

        // ongoing conditions that are no longer seen are resolved
        $ongoing = array_values(array_diff($types, self::EVENT_ONLY));
        if ($ongoing !== []) {
            AhuvaNetworkIssue::query()
                ->whereIn('type', $ongoing)
                ->whereNull('resolved_at')
                ->when($seen !== [], fn ($q) => $q->whereNotIn('fingerprint', $seen))
                ->update(['resolved_at' => $now]);
        }

        return $new;
    }
}
