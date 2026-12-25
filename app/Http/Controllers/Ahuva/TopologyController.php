<?php

/**
 * TopologyController.php
 *
 * Ahuva NMS live topology: physical (L2) and logical (L3) views, end devices,
 * path trace and topology history.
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

namespace App\Http\Controllers\Ahuva;

use App\Http\Controllers\Controller;
use App\Models\AhuvaNetworkIssue;
use App\Models\AhuvaTopologySnapshot;
use App\Models\Device;
use App\Models\DeviceGroup;
use App\Services\Ahuva\Fingerprint\DeviceType;
use App\Services\Ahuva\Topology\PathFinder;
use App\Services\Ahuva\Topology\SnapshotService;
use App\Services\Ahuva\Topology\TopologyBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TopologyController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Device::class);

        $types = [];
        foreach (DeviceType::cases() as $type) {
            $types[$type->value] = ['label' => $type->label(), 'glyph' => $type->glyph()];
        }
        $types['subnet'] = ['label' => __('IP subnet'), 'glyph' => "\u{f0c2}"];

        return view('ahuva.topology', [
            'groups' => DeviceGroup::query()->hasAccess($request->user())->orderBy('name')->get(['id', 'name']),
            'types' => $types,
            'canSeeHistory' => $request->user()->can('viewAll', Device::class),
        ]);
    }

    public function data(Request $request, TopologyBuilder $builder): JsonResponse
    {
        $this->authorize('viewAny', Device::class);
        $validated = $request->validate([
            'view' => 'nullable|in:l2,l3',
            'endpoints' => 'nullable|boolean',
            'group' => 'nullable|integer',
        ]);

        $graph = $builder->build($request->user(), [
            'view' => $validated['view'] ?? 'l2',
            'endpoints' => (bool) ($validated['endpoints'] ?? false),
            'group' => isset($validated['group']) ? (int) $validated['group'] : null,
        ]);

        // mark devices that have open network issues
        $deviceIds = array_filter(array_map(fn ($n) => $n['device_id'] ?? null, $graph['nodes']));
        $issues = AhuvaNetworkIssue::query()->active()->whereIn('device_id', $deviceIds)
            ->selectRaw('device_id, max(case severity when \'critical\' then 3 when \'warning\' then 2 else 1 end) as level, count(*) as issues')
            ->groupBy('device_id')->toBase()->get()->keyBy('device_id');
        foreach ($graph['nodes'] as &$node) {
            if (isset($node['device_id'], $issues[$node['device_id']])) {
                $node['issues'] = (int) $issues[$node['device_id']]->issues;
                $node['issue_level'] = [1 => 'info', 2 => 'warning', 3 => 'critical'][(int) $issues[$node['device_id']]->level];
            }
        }
        unset($node);

        return response()->json($graph);
    }

    public function path(Request $request, TopologyBuilder $builder, PathFinder $finder): JsonResponse
    {
        $this->authorize('viewAny', Device::class);
        $validated = $request->validate([
            'from' => 'required|string|max:64',
            'to' => 'required|string|max:64',
            'endpoints' => 'nullable|boolean',
        ]);

        $graph = $builder->build($request->user(), ['view' => 'l2', 'endpoints' => (bool) ($validated['endpoints'] ?? false)]);

        return response()->json($finder->find($graph['edges'], $validated['from'], $validated['to']));
    }

    public function snapshots(Request $request): JsonResponse
    {
        $this->authorize('viewAll', Device::class);

        return response()->json(AhuvaTopologySnapshot::query()->latest('taken_at')->limit(500)
            ->get(['id', 'taken_at', 'node_count', 'edge_count', 'endpoint_count']));
    }

    public function diff(AhuvaTopologySnapshot $snapshot, SnapshotService $snapshots): JsonResponse
    {
        $this->authorize('viewAll', Device::class);

        return response()->json(['snapshot' => $snapshot->only(['id', 'taken_at', 'node_count', 'edge_count'])] + $snapshots->diff($snapshot));
    }
}
