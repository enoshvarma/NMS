<?php

/**
 * SnapshotService.php
 *
 * Saves a copy of the physical topology every hour (only when it changed, or
 * once a day) so the Topology page can show the network as it was and what
 * changed since, and removes old copies.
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

namespace App\Services\Ahuva\Topology;

use App\Models\AhuvaEndpoint;
use App\Models\AhuvaTopologySnapshot;

class SnapshotService
{
    public const int KEEP_DAYS = 90;

    public function __construct(
        private readonly TopologyBuilder $builder,
    ) {
    }

    public function take(bool $force = false): ?AhuvaTopologySnapshot
    {
        $skeleton = $this->builder->skeleton();
        ksort($skeleton['nodes']);
        ksort($skeleton['edges']);

        $last = AhuvaTopologySnapshot::query()->latest('taken_at')->first();
        $unchanged = $last !== null
            && array_keys((array) ($last->graph['nodes'] ?? [])) === array_keys($skeleton['nodes'])
            && array_keys((array) ($last->graph['edges'] ?? [])) === array_keys($skeleton['edges']);

        AhuvaTopologySnapshot::query()->where('taken_at', '<', now()->subDays(self::KEEP_DAYS))->delete();

        if (! $force && $unchanged && $last->taken_at?->gt(now()->subDay())) {
            return null;
        }

        return AhuvaTopologySnapshot::create([
            'taken_at' => now(),
            'node_count' => count($skeleton['nodes']),
            'edge_count' => count($skeleton['edges']),
            'endpoint_count' => AhuvaEndpoint::query()->count(),
            'graph' => $skeleton,
        ]);
    }

    /**
     * What changed between a snapshot and now (or between two snapshots).
     *
     * @return array{added_nodes: array<string, string>, removed_nodes: array<string, string>, added_edges: array<string, mixed>, removed_edges: array<string, mixed>}
     */
    public function diff(AhuvaTopologySnapshot $old, ?AhuvaTopologySnapshot $new = null): array
    {
        $before = (array) $old->graph;
        $after = $new->graph ?? $this->builder->skeleton();

        return [
            'added_nodes' => array_diff_key((array) ($after['nodes'] ?? []), (array) ($before['nodes'] ?? [])),
            'removed_nodes' => array_diff_key((array) ($before['nodes'] ?? []), (array) ($after['nodes'] ?? [])),
            'added_edges' => array_diff_key((array) ($after['edges'] ?? []), (array) ($before['edges'] ?? [])),
            'removed_edges' => array_diff_key((array) ($before['edges'] ?? []), (array) ($after['edges'] ?? [])),
        ];
    }
}
