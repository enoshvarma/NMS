<?php

/**
 * EndpointsController.php
 *
 * Ahuva NMS end devices: every device seen in the switch MAC address tables,
 * with the switch port it is plugged into, IP address, brand and identified
 * type (computer, printer, camera, phone, ...).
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
use App\Models\AhuvaEndpoint;
use App\Models\Device;
use App\Services\Ahuva\Fingerprint\DeviceType;
use App\Services\Ahuva\Names;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EndpointsController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', Device::class);

        $types = [];
        foreach (DeviceType::cases() as $type) {
            $types[$type->value] = ['label' => $type->label(), 'glyph' => $type->glyph()];
        }

        return view('ahuva.endpoints', ['types' => $types]);
    }

    public function data(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Device::class);
        $validated = $this->validated($request);

        $query = $this->query($request, $validated);
        $total = (clone $query)->count();
        $perPage = (int) ($validated['per_page'] ?? 50);
        $page = max(1, (int) ($validated['page'] ?? 1));

        $sort = $validated['sort'] ?? 'last_seen';
        $direction = ($validated['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $rows = $query->orderBy($sort, $direction)->orderBy('ahuva_endpoints.id')
            ->forPage($page, $perPage)
            ->get()
            ->map(fn (AhuvaEndpoint $endpoint) => $this->present($endpoint));

        // summary per type for the filter chips (same access and search, no type filter)
        $summary = $this->query($request, array_merge($validated, ['type' => null]))
            ->select('device_type', DB::raw('count(*) as total'))
            ->groupBy('device_type')
            ->pluck('total', 'device_type');

        return response()->json([
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'summary' => $summary,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Device::class);
        $query = $this->query($request, $this->validated($request))->orderBy('ip_address');

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Type', 'Brand', 'Vendor', 'Name', 'IP address', 'MAC address', 'Switch', 'Port', 'VLAN', 'Behind uplink', 'Confidence', 'First seen', 'Last seen'], escape: '');
            foreach ($query->cursor() as $endpoint) {
                /** @var AhuvaEndpoint $endpoint */
                $row = $this->present($endpoint);
                fputcsv($out, array_map($this->csvSafe(...), [
                    $row['type_label'], $row['brand'], $row['vendor'], $row['name'], $row['ip'], $row['mac'],
                    $row['switch'], $row['port'], $row['vlan'], $row['indirect'] ? 'yes' : 'no', $row['confidence'],
                    $row['first_seen'], $row['last_seen'],
                ]), escape: '');
            }
            fclose($out);
        }, 'ahuva-end-devices-' . date('Y-m-d') . '.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'search' => 'nullable|string|max:100',
            'type' => 'nullable|string|max:32',
            'device_id' => 'nullable|integer',
            'port_id' => 'nullable|integer',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|in:25,50,100,250',
            'sort' => 'nullable|in:last_seen,first_seen,ip_address,device_type,vendor,hostname,mac_address',
            'direction' => 'nullable|in:asc,desc',
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return Builder<AhuvaEndpoint>
     */
    private function query(Request $request, array $validated): Builder
    {
        $user = $request->user();
        $search = trim((string) ($validated['search'] ?? ''));

        return AhuvaEndpoint::query()
            ->with(['device:device_id,hostname,sysName,display', 'port:port_id,ifName,ifDescr,ifAlias'])
            ->when(! $user->can('viewAll', Device::class), fn ($q) => $q->whereIn('device_id', Device::query()->hasAccess($user)->select('device_id')))
            ->when(! empty($validated['type']), fn ($q) => $q->where('device_type', $validated['type']))
            ->when(! empty($validated['device_id']), fn ($q) => $q->where('device_id', $validated['device_id']))
            ->when(! empty($validated['port_id']), fn ($q) => $q->where('port_id', $validated['port_id']))
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
                $mac = strtolower((string) preg_replace('/[^0-9a-fA-F]/', '', $search));
                $q->where(fn ($q) => $q->where('ip_address', 'like', $like)
                    ->orWhere('hostname', 'like', $like)
                    ->orWhere('netbios_name', 'like', $like)
                    ->orWhere('vendor', 'like', $like)
                    ->orWhere('brand', 'like', $like)
                    ->orWhere('device_type', 'like', $like)
                    ->when(strlen($mac) >= 4, fn ($q) => $q->orWhere('mac_address', 'like', "%$mac%")));
            });
    }

    /**
     * @return array<string, mixed>
     */
    private function present(AhuvaEndpoint $endpoint): array
    {
        $type = $endpoint->type();

        return [
            'id' => $endpoint->id,
            'mac' => $endpoint->readableMac(),
            'ip' => $endpoint->ip_address,
            'name' => $endpoint->hostname ?: $endpoint->netbios_name,
            'vendor' => $endpoint->vendor,
            'brand' => $endpoint->brand,
            'type' => $type->value,
            'type_label' => $type->label(),
            'glyph' => $type->glyph(),
            'confidence' => $endpoint->type_confidence,
            'reasons' => $endpoint->type_reasons ?? [],
            'device_id' => $endpoint->device_id,
            'switch' => Names::device($endpoint->device),
            'switch_url' => $endpoint->device_id ? url('device/' . $endpoint->device_id) : null,
            'port_id' => $endpoint->port_id,
            'port' => $endpoint->port ? ($endpoint->port->ifName ?: $endpoint->port->ifDescr) : null,
            'port_alias' => $endpoint->port?->ifAlias,
            'port_url' => $endpoint->port_id && $endpoint->device_id ? route('device.port', ['device' => $endpoint->device_id, 'port' => $endpoint->port_id]) : null,
            'vlan' => $endpoint->vlan,
            'indirect' => (bool) $endpoint->indirect,
            'ports' => $endpoint->open_ports ?? [],
            'http_title' => $endpoint->http_title,
            'moves' => $endpoint->move_count,
            'first_seen' => $endpoint->first_seen?->toIso8601String(),
            'last_seen' => $endpoint->last_seen?->toIso8601String(),
        ];
    }

    /**
     * Stop spreadsheet programs from running a cell as a formula.
     */
    private function csvSafe(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }
}
