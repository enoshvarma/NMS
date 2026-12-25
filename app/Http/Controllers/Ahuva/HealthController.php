<?php

/**
 * HealthController.php
 *
 * Ahuva NMS network health: loops, storms, spanning tree instability, MAC
 * flapping, unmanaged switches and topology changes.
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
use App\Models\AhuvaNetworkIssue;
use App\Models\Device;
use App\Services\Ahuva\Names;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\Process\Process;

class HealthController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Device::class);

        return view('ahuva.health', [
            'canAcknowledge' => $request->user()->can('alert.update'),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Device::class);
        $user = $request->user();
        $limited = ! $user->can('viewAll', Device::class);
        $accessible = $limited ? Device::query()->hasAccess($user)->pluck('device_id')->all() : null;

        $base = AhuvaNetworkIssue::query()
            ->with(['device:device_id,hostname,sysName,display', 'port:port_id,ifName,ifDescr', 'remoteDevice:device_id,hostname,sysName,display', 'remotePort:port_id,ifName,ifDescr'])
            ->when($limited, fn ($q) => $q->whereIn('device_id', $accessible));

        $active = (clone $base)->active()
            ->orderByRaw("case severity when 'critical' then 0 when 'warning' then 1 else 2 end")
            ->orderByDesc('last_seen')
            ->limit(500)->get();
        $recent = (clone $base)->whereNotNull('resolved_at')->where('resolved_at', '>', now()->subDays(7))
            ->orderByDesc('resolved_at')->limit(200)->get();

        $endpoints = AhuvaEndpoint::query()->when($limited, fn ($q) => $q->whereIn('device_id', $accessible));

        return response()->json([
            'active' => $active->map(fn ($i) => $this->present($i)),
            'recent' => $recent->map(fn ($i) => $this->present($i)),
            'summary' => [
                'critical' => $active->where('severity', 'critical')->count(),
                'warning' => $active->where('severity', 'warning')->count(),
                'info' => $active->where('severity', 'info')->count(),
                'loops' => $active->whereIn('type', ['loop_self', 'loop_redundant', 'mac_flap', 'syslog_loop'])->count(),
                'storms' => $active->whereIn('type', ['broadcast_storm', 'multicast_storm'])->count(),
                'stp' => $active->whereIn('type', ['stp_changes', 'stp_root_change'])->count(),
                'endpoints' => (clone $endpoints)->count(),
                'endpoints_new_24h' => (clone $endpoints)->where('first_seen', '>', now()->subDay())->count(),
            ],
            'last_check' => Cache::get('ahuva-health-last-run'),
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    public function acknowledge(Request $request, AhuvaNetworkIssue $issue): JsonResponse
    {
        $this->authorize('alert.update');
        if ($issue->device_id && ! $request->user()->can('view', $issue->device)) {
            abort(403);
        }

        $ack = $request->boolean('acknowledge', true);
        $issue->acknowledged_at = $ack ? now() : null;
        $issue->acknowledged_by = $ack ? $request->user()->username : null;
        $issue->save();

        return response()->json(['issue' => $this->present($issue)]);
    }

    public function check(): JsonResponse
    {
        $this->authorize('alert.update');

        $command = escapeshellarg(base_path('lnms')) . ' ahuva:health';
        try {
            Process::fromShellCommandline("nohup setsid $command > /dev/null 2>&1 &")->setTimeout(10)->run();
        } catch (\Throwable $e) {
            Log::warning('Ahuva NMS could not start the network health check: ' . $e->getMessage());

            return response()->json(['message' => __('ahuva.health.check_failed')], 500);
        }

        return response()->json(['message' => __('ahuva.health.check_started')]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(AhuvaNetworkIssue $issue): array
    {
        return [
            'id' => $issue->id,
            'type' => $issue->type,
            'type_label' => __('ahuva.health.types.' . $issue->type),
            'severity' => $issue->severity,
            'title' => $issue->title,
            'details' => $issue->details ?? [],
            'advice' => $issue->details['advice'] ?? null,
            'device' => Names::device($issue->device),
            'device_url' => $issue->device_id ? url('device/' . $issue->device_id) : null,
            'port' => $issue->port ? ($issue->port->ifName ?: $issue->port->ifDescr) : null,
            'port_url' => $issue->port_id && $issue->device_id ? route('device.port', ['device' => $issue->device_id, 'port' => $issue->port_id]) : null,
            'remote_device' => Names::device($issue->remoteDevice),
            'remote_port' => $issue->remotePort ? ($issue->remotePort->ifName ?: $issue->remotePort->ifDescr) : null,
            'count' => $issue->count,
            'first_seen' => $issue->first_seen?->toIso8601String(),
            'last_seen' => $issue->last_seen?->toIso8601String(),
            'resolved_at' => $issue->resolved_at?->toIso8601String(),
            'acknowledged' => $issue->acknowledged_at !== null,
            'acknowledged_by' => $issue->acknowledged_by,
        ];
    }
}
