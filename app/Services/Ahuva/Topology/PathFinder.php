<?php

/**
 * PathFinder.php
 *
 * Finds the path between two points of the topology graph (devices or end
 * devices), hop by hop, for the "trace path" tool on the Topology page.
 * Links that are down or blocked by spanning tree are avoided when another
 * path exists.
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

class PathFinder
{
    /**
     * @param  array<int, array<string, mixed>>  $edges  edges as built by TopologyBuilder
     * @return array{nodes: string[], edges: string[], found: bool, avoided_blocked: bool}
     */
    public function find(array $edges, string $from, string $to): array
    {
        if ($from === $to) {
            return ['nodes' => [$from], 'edges' => [], 'found' => true, 'avoided_blocked' => false];
        }

        // first try only healthy links, then allow blocked and down links
        $healthy = array_values(array_filter($edges, fn ($e) => ($e['status'] ?? 'up') === 'up'));
        $result = $this->bfs($healthy, $from, $to);
        if ($result !== null) {
            return $result + ['found' => true, 'avoided_blocked' => count($healthy) !== count($edges)];
        }

        $result = $this->bfs($edges, $from, $to);

        return $result !== null
            ? $result + ['found' => true, 'avoided_blocked' => false]
            : ['nodes' => [], 'edges' => [], 'found' => false, 'avoided_blocked' => false];
    }

    /**
     * @param  array<int, array<string, mixed>>  $edges
     * @return array{nodes: string[], edges: string[]}|null
     */
    private function bfs(array $edges, string $from, string $to): ?array
    {
        $adjacency = [];
        foreach ($edges as $edge) {
            $adjacency[$edge['from']][] = [$edge['to'], $edge['id']];
            $adjacency[$edge['to']][] = [$edge['from'], $edge['id']];
        }

        if (! isset($adjacency[$from]) || ! isset($adjacency[$to])) {
            return null;
        }

        $previous = [$from => null];
        $queue = [$from];
        while ($queue !== []) {
            $current = array_shift($queue);
            if ($current === $to) {
                break;
            }
            foreach ($adjacency[$current] as [$next, $edgeId]) {
                if (! array_key_exists($next, $previous)) {
                    $previous[$next] = [$current, $edgeId];
                    $queue[] = $next;
                }
            }
        }

        if (! array_key_exists($to, $previous)) {
            return null;
        }

        $nodes = [$to];
        $edgeIds = [];
        $step = $to;
        while ($previous[$step] !== null) {
            [$step, $edgeId] = $previous[$step];
            $nodes[] = $step;
            $edgeIds[] = $edgeId;
        }

        return ['nodes' => array_reverse($nodes), 'edges' => array_reverse($edgeIds)];
    }
}
