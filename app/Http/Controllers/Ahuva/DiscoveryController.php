<?php

/**
 * DiscoveryController.php
 *
 * Ahuva NMS device discovery: found hosts with their identified type and a
 * recommendation, live scan progress, add / ignore, and the scan settings.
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

use App\Facades\LibrenmsConfig;
use App\Http\Controllers\Controller;
use App\Models\AhuvaDiscoveredHost;
use App\Models\AhuvaScanRun;
use App\Models\Device;
use App\Services\Ahuva\AhuvaSettings;
use App\Services\Ahuva\Discovery\DiscoveryService;
use App\Services\Ahuva\Names;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use LibreNMS\Util\IP;
use Symfony\Component\Process\Process;

class DiscoveryController extends Controller
{
    /** Largest network one entry may be, so a typing mistake cannot start a huge scan. */
    private const int MIN_PREFIX = 16;

    public function index(Request $request, AhuvaSettings $settings): View
    {
        $this->authorize('create', Device::class);

        return view('ahuva.discovery', [
            'settings' => [
                'enabled' => $settings->discoveryEnabled(),
                'networks' => implode("\n", (array) LibrenmsConfig::get('ahuva.discovery.networks', [])),
                'exclude' => implode("\n", (array) LibrenmsConfig::get('ahuva.discovery.exclude', [])),
                'scan_interval' => $settings->scanIntervalHours(),
                'auto_add' => $settings->autoAdd(),
                'tcp_probes' => $settings->tcpProbes(),
                'max_hosts' => $settings->maxHosts(),
            ],
            'canEditSettings' => $request->user()->can('settings.update'),
            'hasSnmpCredentials' => \LibreNMS\Scan\ScanOptions::defaultSnmpConfigs() !== [],
        ]);
    }

    public function hosts(Request $request): JsonResponse
    {
        $this->authorize('create', Device::class);
        $validated = $request->validate([
            'status' => 'nullable|in:new,ignored,added,known,all',
            'recommendation' => 'nullable|in:add,add_ping,needs_snmp,track,none,all',
            'search' => 'nullable|string|max:100',
        ]);

        $status = $validated['status'] ?? 'new';
        $recommendation = $validated['recommendation'] ?? 'all';
        $search = trim((string) ($validated['search'] ?? ''));

        $query = AhuvaDiscoveredHost::query()
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($recommendation !== 'all', fn ($q) => $q->where('recommendation', $recommendation))
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
                $mac = strtolower((string) preg_replace('/[^0-9a-fA-F]/', '', $search));
                $q->where(fn ($q) => $q->where('address', 'like', $like)
                    ->orWhere('hostname', 'like', $like)
                    ->orWhere('sys_name', 'like', $like)
                    ->orWhere('vendor', 'like', $like)
                    ->orWhere('brand', 'like', $like)
                    ->orWhere('device_type', 'like', $like)
                    ->when(strlen($mac) >= 4, fn ($q) => $q->orWhere('mac_address', 'like', "%$mac%")));
            })
            ->orderByRaw("case recommendation when 'add' then 0 when 'needs_snmp' then 1 when 'add_ping' then 2 when 'track' then 3 else 4 end")
            ->orderBy('ip_address');

        $total = $query->count();
        $hosts = $query->limit(2000)->get()->map(fn (AhuvaDiscoveredHost $host) => $this->present($host));

        $counts = AhuvaDiscoveredHost::query()->selectRaw('status, recommendation, count(*) as total')->groupBy('status', 'recommendation')->get();

        return response()->json([
            'hosts' => $hosts,
            'total' => $total,
            'counts' => [
                'new' => (int) $counts->where('status', 'new')->sum('total'),
                'recommended' => (int) $counts->where('status', 'new')->where('recommendation', 'add')->sum('total'),
                'needs_snmp' => (int) $counts->where('status', 'new')->where('recommendation', 'needs_snmp')->sum('total'),
                'ignored' => (int) $counts->where('status', 'ignored')->sum('total'),
                'monitored' => (int) $counts->whereIn('status', ['added', 'known'])->sum('total'),
            ],
            'last_run' => AhuvaScanRun::query()->latest('id')->first(),
        ]);
    }

    public function scan(AhuvaSettings $settings): JsonResponse
    {
        $this->authorize('create', Device::class);

        if ($settings->networks() === []) {
            return response()->json(['message' => __('ahuva.discovery.no_networks')], 422);
        }

        $running = AhuvaScanRun::query()->whereIn('status', ['queued', 'running'])->where('created_at', '>', now()->subHours(6))->latest('id')->first();
        if ($running) {
            return response()->json(['run' => $running, 'message' => __('ahuva.discovery.already_running')]);
        }

        $run = AhuvaScanRun::create(['status' => 'queued', 'trigger' => 'web', 'targets' => count(app(DiscoveryService::class)->targets())])->refresh();
        $this->background(['ahuva:scan', '--run=' . $run->id]);

        return response()->json(['run' => $run]);
    }

    public function run(AhuvaScanRun $run): JsonResponse
    {
        $this->authorize('create', Device::class);

        return response()->json(['run' => $run]);
    }

    public function add(Request $request, AhuvaDiscoveredHost $host, DiscoveryService $discovery): JsonResponse
    {
        $this->authorize('create', Device::class);

        $result = $discovery->add($host, $request->boolean('ping_only'));

        return response()->json([
            'added' => $result->added(),
            'outcome' => $result->outcome->name,
            'message' => $result->added()
                ? __('ahuva.discovery.added', ['name' => Names::device($result->device) ?? $host->ip_address])
                : ($result->message ?: __('ahuva.discovery.outcome.' . strtolower($result->outcome->name))),
            'device_id' => $result->device?->device_id,
            'host' => $this->present($host->refresh()),
        ], $result->added() ? 200 : 422);
    }

    public function addRecommended(DiscoveryService $discovery): JsonResponse
    {
        $this->authorize('create', Device::class);

        $added = 0;
        $failed = [];
        $hosts = AhuvaDiscoveredHost::query()->where('status', 'new')->where('recommendation', 'add')->orderBy('ip_address')->limit(50)->get();
        foreach ($hosts as $host) {
            $result = $discovery->add($host);
            if ($result->added()) {
                $added++;
            } else {
                $failed[] = $host->ip_address . ': ' . ($result->message ?: $result->outcome->name);
            }
        }

        return response()->json([
            'added' => $added,
            'failed' => $failed,
            'remaining' => AhuvaDiscoveredHost::query()->where('status', 'new')->where('recommendation', 'add')->count(),
            'message' => __('ahuva.discovery.added_many', ['count' => $added]),
        ]);
    }

    public function ignore(Request $request, AhuvaDiscoveredHost $host, DiscoveryService $discovery): JsonResponse
    {
        $this->authorize('create', Device::class);

        $host->status = $request->boolean('ignore', true) ? 'ignored' : 'new';
        $discovery->classifyAndRecommend($host);
        $host->save();

        return response()->json(['host' => $this->present($host)]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $this->authorize('settings.update');

        $validated = $request->validate([
            'networks' => 'nullable|string|max:10000',
            'exclude' => 'nullable|string|max:10000',
            'scan_interval' => 'required|integer|min:0|max:168',
            'auto_add' => 'required|boolean',
            'tcp_probes' => 'required|boolean',
            'enabled' => 'required|boolean',
        ]);

        $networks = $this->parseNetworks((string) ($validated['networks'] ?? ''), 'networks', true);
        $exclude = $this->parseNetworks((string) ($validated['exclude'] ?? ''), 'exclude', false);

        LibrenmsConfig::persist('ahuva.discovery.networks', $networks);
        LibrenmsConfig::persist('ahuva.discovery.exclude', $exclude);
        LibrenmsConfig::persist('ahuva.discovery.scan_interval', (int) $validated['scan_interval']);
        LibrenmsConfig::persist('ahuva.discovery.auto_add', (bool) $validated['auto_add']);
        LibrenmsConfig::persist('ahuva.discovery.tcp_probes', (bool) $validated['tcp_probes']);
        LibrenmsConfig::persist('ahuva.discovery.enabled', (bool) $validated['enabled']);

        return response()->json([
            'message' => __('ahuva.discovery.settings_saved'),
            'networks' => $networks,
            'exclude' => $exclude,
            'targets' => count(app(DiscoveryService::class)->targets()),
        ]);
    }

    /**
     * @return string[]
     */
    private function parseNetworks(string $input, string $field, bool $limitSize): array
    {
        $networks = [];
        foreach (preg_split('/[\s,;]+/', $input) ?: [] as $entry) {
            if ($entry === '') {
                continue;
            }
            try {
                $ip = IP::parse($entry);
            } catch (\Throwable) {
                throw \Illuminate\Validation\ValidationException::withMessages([$field => __('ahuva.discovery.invalid_network', ['network' => $entry])]);
            }
            if ($limitSize && ($ip->getFamily() !== 'ipv4' || $ip->cidr < self::MIN_PREFIX)) {
                throw \Illuminate\Validation\ValidationException::withMessages([$field => __('ahuva.discovery.network_too_large', ['network' => $entry, 'prefix' => self::MIN_PREFIX])]);
            }
            $networks[] = (string) $ip;
        }

        return array_values(array_unique($networks));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(AhuvaDiscoveredHost $host): array
    {
        $type = $host->type();

        return [
            'id' => $host->id,
            'address' => $host->address,
            'ip' => $host->ip_address,
            'mac' => $host->mac_address ? implode(':', str_split($host->mac_address, 2)) : null,
            'vendor' => $host->vendor,
            'brand' => $host->brand,
            'name' => $host->sys_name ?: $host->hostname ?: $host->netbios_name,
            'hostname' => $host->hostname,
            'sys_descr' => $host->sys_descr ? mb_substr($host->sys_descr, 0, 300) : null,
            'type' => $type->value,
            'type_label' => $type->label(),
            'glyph' => $type->glyph(),
            'confidence' => $host->type_confidence,
            'reasons' => $host->type_reasons ?? [],
            'snmp' => $host->snmp_version,
            'ping' => $host->ping_alive,
            'ports' => $host->open_ports ?? [],
            'http_title' => $host->http_title,
            'sources' => $host->sourceList(),
            'seen_via' => $host->seen_via,
            'recommendation' => $host->recommendation,
            'reason' => $host->recommendation_reason,
            'status' => $host->status,
            'device_id' => $host->device_id,
            'device_url' => $host->device_id ? url('device/' . $host->device_id) : null,
            'last_seen' => $host->last_seen?->toIso8601String(),
            'monitorable' => $type->isMonitorable() || $type->isInfrastructure() || $host->snmp_secret_id !== null,
        ];
    }

    /**
     * Start an lnms command that keeps running after this request ends.
     *
     * @param  string[]  $arguments  fixed command names and integer ids only, never user input
     */
    private function background(array $arguments): void
    {
        $command = implode(' ', array_map('escapeshellarg', array_merge([base_path('lnms')], $arguments)));
        try {
            Process::fromShellCommandline("nohup setsid $command > /dev/null 2>&1 &")->setTimeout(10)->run();
        } catch (\Throwable $e) {
            // the scheduler picks up queued scans within five minutes
            Log::warning('Ahuva NMS could not start a background scan: ' . $e->getMessage());
        }
    }
}
