<?php

/**
 * HomeData.php
 *
 * Data for the Ahuva NMS home page widgets. Every number comes from the database or the
 * round-robin files; a set with no data source returns null and the widget shows an empty state.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @link       https://github.com/enoshvarma/NMS
 *
 * @copyright  2026 Ahuva NMS
 */

namespace App\Services\Ahuva\Home;

use App\Facades\LibrenmsConfig;
use App\Facades\Rrd;
use App\Models\Device;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use LibreNMS\RRD\Backend\RrdBackendInterface;
use LibreNMS\Util\Version;
use Throwable;

class HomeData
{
    public const SETS = [
        'summary', 'categories', 'sites', 'alerts', 'history', 'ribbon', 'latency', 'traffic', 'top',
        'resources', 'events', 'availability', 'groups', 'schedule', 'sensors', 'system', 'panel',
        'levels', 'endpoints', 'apps', 'changes', 'issues', 'devices',
    ];

    public const RANGES = ['1h' => 3600, '24h' => 86400, '7d' => 604800];

    // device types are grouped into six categories for the gauges and the site table
    private const CATEGORIES = [
        'network' => ['network'],
        'wireless' => ['wireless'],
        'firewall' => ['firewall'],
        'server' => ['server', 'appliance', 'workstation'],
        'storage' => ['storage'],
        'power' => ['power', 'environment'],
    ];

    /** @var int[]|null null means every device */
    private ?array $deviceIds;

    private int $now;

    public function __construct(private readonly User $user, private readonly int $range = 86400)
    {
        $this->deviceIds = \Permissions::canAccessAllDevices($user) ? null : Device::query()->hasAccess($user)->pluck('device_id')->all();
        $this->now = time();
    }

    /**
     * @param  string[]  $sets
     */
    public function get(array $sets): array
    {
        $out = [];
        foreach (array_intersect($sets, self::SETS) as $set) {
            try {
                $out[$set] = $this->{$set}();
            } catch (Throwable $e) {
                report($e);
                $out[$set] = ['error' => true];
            }
        }

        return $out;
    }

    /** polling interval in seconds: data older than two rounds is stale */
    public static function pollInterval(): int
    {
        return max(60, (int) LibrenmsConfig::get('rrd.step', 300));
    }

    private function scoped(Builder $query, string $column = 'device_id'): Builder
    {
        return $this->deviceIds === null ? $query : $query->whereIn($column, $this->deviceIds);
    }

    private function devicesQuery(): Builder
    {
        return $this->scoped(DB::table('devices'), 'devices.device_id');
    }

    /** state of a device row: up, down, disabled or ignored */
    private static function deviceState(object $d): string
    {
        if ($d->disabled) {
            return 'disabled';
        }
        if ($d->ignore) {
            return 'ignored';
        }

        return $d->status ? 'up' : 'down';
    }

    private static function category(?string $type): string
    {
        foreach (self::CATEGORIES as $category => $types) {
            if (in_array($type, $types, true)) {
                return $category;
            }
        }

        return 'other';
    }

    /** active alerts with their severity, worst first */
    private function activeAlerts(int $limit = 200): array
    {
        return $this->scoped(DB::table('alerts')
            ->join('alert_rules', 'alert_rules.id', '=', 'alerts.rule_id')
            ->join('devices', 'devices.device_id', '=', 'alerts.device_id')
            ->where('alerts.state', '!=', 0)
            ->select('alerts.id', 'alerts.device_id', 'alerts.state', 'alerts.timestamp', 'alerts.note', 'alert_rules.name as rule', 'alert_rules.severity', 'devices.hostname', 'devices.sysName', 'devices.display'),
            'alerts.device_id')
            ->orderByRaw("case alert_rules.severity when 'critical' then 0 when 'warning' then 1 else 2 end")
            ->orderByDesc('alerts.timestamp')
            ->limit($limit)->get()->all();
    }

    private static function name(object $d): string
    {
        return (string) ($d->display ?: ($d->sysName ?: $d->hostname));
    }

    // ------------------------------------------------------------------ sets

    private function summary(): array
    {
        $devices = $this->devicesQuery()->select('status', 'disabled', 'ignore')->get();
        $states = ['up' => 0, 'down' => 0, 'disabled' => 0, 'ignored' => 0];
        foreach ($devices as $d) {
            $states[self::deviceState($d)]++;
        }

        $ports = $this->scoped(DB::table('ports'))->where('deleted', 0)
            ->selectRaw("sum(ifAdminStatus = 'up' and ifOperStatus = 'up') as up, sum(ifAdminStatus = 'up' and ifOperStatus != 'up') as down, sum(ifAdminStatus = 'down') as admin_down, count(*) as total")
            ->first();

        $alerts = ['critical' => 0, 'warning' => 0, 'ok' => 0, 'acknowledged' => 0];
        foreach ($this->activeAlerts(10000) as $a) {
            $alerts[$a->severity] = ($alerts[$a->severity] ?? 0) + 1;
            if ((int) $a->state === 2) {
                $alerts['acknowledged']++;
            }
        }

        $services = $this->scoped(DB::table('services'))->where('service_disabled', 0)
            ->selectRaw('sum(service_status = 0) as ok, sum(service_status = 1) as warning, sum(service_status = 2) as critical, count(*) as total')->first();

        $sensors = $this->scoped(DB::table('sensors'))->where('sensor_deleted', 0)
            ->selectRaw('count(*) as total, sum((sensor_limit is not null and sensor_current > sensor_limit) or (sensor_limit_low is not null and sensor_current < sensor_limit_low)) as alerting')->first();

        $issues = $this->scoped(DB::table('ahuva_network_issues'))->whereNull('resolved_at')
            ->selectRaw("sum(severity = 'critical') as critical, sum(severity = 'warning') as warning, count(*) as total")->first();

        return [
            'devices' => $states + ['total' => count($devices)],
            'ports' => ['total' => (int) $ports->total, 'up' => (int) $ports->up, 'down' => (int) $ports->down, 'admin_down' => (int) $ports->admin_down],
            'alerts' => $alerts + ['total' => $alerts['critical'] + $alerts['warning'] + $alerts['ok']],
            'services' => ['total' => (int) $services->total, 'ok' => (int) $services->ok, 'warning' => (int) $services->warning, 'critical' => (int) $services->critical],
            'sensors' => ['total' => (int) $sensors->total, 'alerting' => (int) $sensors->alerting],
            'endpoints' => $this->scoped(DB::table('ahuva_endpoints'))->count(),
            'issues' => ['total' => (int) $issues->total, 'critical' => (int) $issues->critical, 'warning' => (int) $issues->warning],
        ];
    }

    private function categories(): array
    {
        $out = [];
        foreach (array_keys(self::CATEGORIES) + [6 => 'other'] as $category) {
            $out[$category] = ['total' => 0, 'up' => 0, 'down' => 0];
        }
        foreach ($this->devicesQuery()->where('disabled', 0)->where('ignore', 0)->select('type', 'status')->get() as $d) {
            $c = self::category($d->type);
            $out[$c]['total']++;
            $out[$c][$d->status ? 'up' : 'down']++;
        }
        foreach ($out as &$c) {
            $c['health'] = $c['total'] ? round($c['up'] / $c['total'] * 100, 1) : null;
        }

        return $out;
    }

    private function sites(): array
    {
        $alerts = [];
        foreach ($this->activeAlerts(10000) as $a) {
            $alerts[$a->device_id][] = $a->severity;
        }

        $sites = [];
        $rows = $this->devicesQuery()->leftJoin('locations', 'locations.id', '=', 'devices.location_id')
            ->select('devices.device_id', 'devices.hostname', 'devices.sysName', 'devices.display', 'devices.type', 'devices.status', 'devices.disabled', 'devices.ignore', 'locations.location')
            ->orderBy('locations.location')->get();
        foreach ($rows as $d) {
            $site = $d->location ?: '';
            $sites[$site] ??= ['name' => $site, 'total' => 0, 'up' => 0, 'down' => 0, 'alerts' => 0, 'critical' => 0, 'affected' => 0, 'categories' => [], 'devices' => []];
            $state = self::deviceState($d);
            $severities = $alerts[$d->device_id] ?? [];
            if ($state === 'up' && in_array('critical', $severities, true)) {
                $state = 'critical';
            } elseif ($state === 'up' && $severities) {
                $state = 'warning';
            }
            $s = $sites[$site];
            if (! in_array(self::deviceState($d), ['disabled', 'ignored'], true)) {
                $s['total']++;
                $s[$d->status ? 'up' : 'down']++;
                // a device that is down or has a critical alert counts in full, one with only warnings counts half
                $s['affected'] += (! $d->status || in_array('critical', $severities, true)) ? 1 : ($severities ? 0.5 : 0);
                $c = self::category($d->type);
                $cat = $s['categories'][$c] ?? ['total' => 0, 'up' => 0];
                $cat['total']++;
                $cat['up'] += $d->status ? 1 : 0;
                $s['categories'][$c] = $cat;
            }
            $s['alerts'] += count($severities);
            $s['critical'] += count(array_keys($severities, 'critical', true));
            if (count($s['devices']) < 200) {
                $s['devices'][] = ['id' => $d->device_id, 'name' => self::name($d), 'category' => self::category($d->type), 'state' => $state];
            }
            $sites[$site] = $s;
        }

        foreach ($sites as $key => $s) {
            $s['health'] = $s['total'] ? round($s['up'] / $s['total'] * 100, 1) : null;
            $s['categories'] = array_map(fn (array $c): array => $c + ['health' => round($c['up'] / $c['total'] * 100, 1)], $s['categories']);
            // score: 100 × (1 − affected devices ÷ devices), see GUIDE.md
            $s['score'] = $s['total'] ? round(100 * (1 - $s['affected'] / $s['total'])) : null;
            $sites[$key] = $s;
        }

        return array_values($sites);
    }

    private function alerts(): array
    {
        return array_map(fn ($a) => [
            'id' => $a->id,
            'device_id' => $a->device_id,
            'device' => self::name($a),
            'rule' => $a->rule,
            'severity' => $a->severity,
            'acknowledged' => (int) $a->state === 2,
            'note' => $a->note ? mb_substr((string) $a->note, 0, 200) : null,
            'since' => strtotime((string) $a->timestamp) ?: null,
        ], $this->activeAlerts(50));
    }

    /**
     * Alert intervals in the range, from the alert log: [device_id, severity, start, end|null].
     * Device outages count as critical.
     */
    private function intervals(int $from): array
    {
        $severity = DB::table('alert_rules')->pluck('severity', 'id')->all();

        $before = $this->scoped(DB::table('alert_log'))
            ->where('time_logged', '<', date('Y-m-d H:i:s', $from))
            ->selectRaw('rule_id, device_id, max(id) as id')->groupBy('rule_id', 'device_id');
        $open = DB::table('alert_log')->joinSub($before, 'last', 'last.id', '=', 'alert_log.id')
            ->where('alert_log.state', '!=', 0)->select('alert_log.rule_id', 'alert_log.device_id')->get();

        $active = [];
        foreach ($open as $row) {
            $active[$row->rule_id . ':' . $row->device_id] = [$row->device_id, $severity[$row->rule_id] ?? 'warning', $from, null];
        }

        $intervals = [];
        $logs = $this->scoped(DB::table('alert_log'))->where('time_logged', '>=', date('Y-m-d H:i:s', $from))
            ->orderBy('id')->select('rule_id', 'device_id', 'state', 'time_logged')->limit(50000)->get();
        foreach ($logs as $row) {
            $key = $row->rule_id . ':' . $row->device_id;
            $time = strtotime((string) $row->time_logged);
            if ((int) $row->state === 0) {
                if (isset($active[$key])) {
                    $active[$key][3] = $time;
                    $intervals[] = $active[$key];
                    unset($active[$key]);
                }
            } elseif (! isset($active[$key])) {
                $active[$key] = [$row->device_id, $severity[$row->rule_id] ?? 'warning', $time, null];
            }
        }
        array_push($intervals, ...array_values($active));

        $outages = $this->scoped(DB::table('device_outages'))
            ->where(fn ($q) => $q->whereNull('up_again')->orWhere('up_again', '>=', $from))
            ->where('going_down', '<=', $this->now)->select('device_id', 'going_down', 'up_again')->limit(50000)->get();
        foreach ($outages as $o) {
            $intervals[] = [$o->device_id, 'down', max($from, (int) $o->going_down), $o->up_again ? (int) $o->up_again : null];
        }

        return $intervals;
    }

    /** per time step: devices with an active critical or warning, and a health score */
    private function timeline(int $from, int $step): array
    {
        $total = max(1, $this->devicesQuery()->where('disabled', 0)->where('ignore', 0)->count());
        $intervals = $this->intervals($from);
        $points = [];
        for ($t = $from; $t <= $this->now; $t += $step) {
            $critical = [];
            $warning = [];
            foreach ($intervals as [$device, $sev, $start, $end]) {
                if ($start <= $t + $step && ($end === null || $end >= $t)) {
                    if ($sev === 'critical' || $sev === 'down') {
                        $critical[$device] = true;
                    } else {
                        $warning[$device] = true;
                    }
                }
            }
            $warning = array_diff_key($warning, $critical);
            $points[] = [
                't' => $t,
                'critical' => count($critical),
                'warning' => count($warning),
                'score' => round(100 * (1 - min($total, count($critical) + 0.5 * count($warning)) / $total), 1),
            ];
        }

        return $points;
    }

    private function history(): array
    {
        $from = $this->now - $this->range;
        $step = max(60, intdiv($this->range, 96));
        $from -= $from % $step;

        $opened = [];
        $rows = $this->scoped(DB::table('alert_log'))->join('alert_rules', 'alert_rules.id', '=', 'alert_log.rule_id')
            ->where('alert_log.state', 1)->where('time_logged', '>=', date('Y-m-d H:i:s', $from))
            ->select('alert_rules.severity', 'time_logged')->limit(50000)->get();
        foreach ($rows as $r) {
            $bucket = intdiv(strtotime((string) $r->time_logged) - $from, $step);
            $opened[$bucket][$r->severity] = ($opened[$bucket][$r->severity] ?? 0) + 1;
        }

        $points = $this->timeline($from, $step);
        foreach ($points as $i => &$p) {
            $p['opened'] = $opened[$i] ?? [];
        }

        return ['step' => $step, 'points' => $points];
    }

    private function ribbon(): array
    {
        $from = $this->now - 3 * 3600;
        $from -= $from % 60;

        return array_map(fn ($p) => [
            't' => $p['t'],
            'state' => $p['critical'] > 0 ? 'poor' : ($p['warning'] > 0 ? 'fair' : 'good'),
        ], $this->timeline($from, 60));
    }

    /** reads several round-robin series at once and averages or sums them per point */
    private function rrdSeries(array $defs, int $points, string $mode): ?array
    {
        if ($defs === []) {
            return null;
        }

        $export = app(RrdBackendInterface::class)->xport(['--start', (string) ($this->now - $this->range), '--end', (string) $this->now, '--maxrows', (string) $points, ...$defs]);
        $result = [];
        foreach ($export as $legend => $values) {
            [$series] = explode('_', $legend, 2);
            foreach ($values as $time => $value) {
                if ($value === null || is_nan($value)) {
                    continue;
                }
                $result[$series][$time][] = $value;
            }
        }
        if ($result === []) {
            return null;
        }

        $times = array_keys(reset($export));
        $out = ['t' => $times];
        foreach ($result as $series => $byTime) {
            $out[$series] = array_map(function ($t) use ($byTime, $mode) {
                if (! isset($byTime[$t])) {
                    return null; // a gap, never zero
                }

                return $mode === 'sum' ? array_sum($byTime[$t]) : array_sum($byTime[$t]) / count($byTime[$t]);
            }, $times);
        }

        return $out;
    }

    private function latency(): ?array
    {
        $devices = $this->devicesQuery()->where('disabled', 0)->where('ignore', 0)->orderBy('device_id')->limit(40)->pluck('hostname');
        $defs = [];
        foreach ($devices as $i => $hostname) {
            $path = Rrd::name($hostname, 'icmp-perf');
            if (! Rrd::checkRrdExists($path)) {
                continue;
            }
            $file = $path->relativePath();
            array_push($defs, "DEF:a$i=$file:avg:AVERAGE", "DEF:x$i=$file:xmt:AVERAGE", "DEF:r$i=$file:rcv:AVERAGE",
                "CDEF:l$i=x$i,0,GT,x$i,r$i,-,x$i,/,100,*,UNKN,IF", "XPORT:a$i:latency_$i", "XPORT:l$i:loss_$i");
        }

        $series = $this->rrdSeries($defs, 96, 'avg');

        return $series ? $series + ['devices' => count($defs) / 6] : null;
    }

    private function traffic(): ?array
    {
        $ports = $this->scoped(DB::table('ports')->join('devices', 'devices.device_id', '=', 'ports.device_id'), 'ports.device_id')
            ->where('ports.deleted', 0)->orderByRaw('coalesce(ifInOctets_rate,0) + coalesce(ifOutOctets_rate,0) desc')
            ->limit(20)->select('devices.hostname', 'ports.ifIndex', 'ports.port_id')->get();
        $defs = [];
        foreach ($ports as $i => $p) {
            $path = Rrd::name($p->hostname, Rrd::portName($p->port_id));
            if (! Rrd::checkRrdExists($path)) {
                continue;
            }
            $file = $path->relativePath();
            array_push($defs, "DEF:i$i=$file:INOCTETS:AVERAGE", "DEF:o$i=$file:OUTOCTETS:AVERAGE",
                "CDEF:ib$i=i$i,8,*", "CDEF:ob$i=o$i,8,*", "XPORT:ib$i:in_$i", "XPORT:ob$i:out_$i");
        }

        $series = $this->rrdSeries($defs, 96, 'sum');

        return $series ? $series + ['ports' => count($defs) / 6] : null;
    }

    private function top(): array
    {
        $name = 'coalesce(nullif(devices.display, \'\'), nullif(devices.sysName, \'\'), devices.hostname)';
        $per = fn (string $table, string $value) => $this->scoped(DB::table($table)->join('devices', 'devices.device_id', '=', "$table.device_id"), "$table.device_id")
            ->where('devices.disabled', 0)
            ->selectRaw("$table.device_id as id, $name as name, avg($value) as value")
            ->groupBy("$table.device_id", 'devices.display', 'devices.sysName', 'devices.hostname')
            ->orderByDesc('value')->limit(10)->get()
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'value' => round((float) $r->value, 1)])->all();

        $traffic = $this->scoped(DB::table('ports')->join('devices', 'devices.device_id', '=', 'ports.device_id'), 'ports.device_id')
            ->where('ports.deleted', 0)
            ->selectRaw("ports.port_id, ports.device_id as id, $name as name, coalesce(nullif(ports.ifAlias, ''), ports.ifName) as port, (coalesce(ifInOctets_rate,0) + coalesce(ifOutOctets_rate,0)) * 8 as value")
            ->orderByDesc('value')->limit(10)->get()
            ->map(fn ($r) => ['id' => $r->id, 'port_id' => $r->port_id, 'name' => $r->name . ' ' . $r->port, 'value' => (float) $r->value])->all();

        $latency = $this->devicesQuery()->join('device_stats', 'device_stats.device_id', '=', 'devices.device_id')
            ->where('devices.disabled', 0)->where('devices.status', 1)->whereNotNull('device_stats.ping_rtt_last')
            ->selectRaw("devices.device_id as id, $name as name, device_stats.ping_rtt_last as value")->orderByDesc('value')->limit(10)->get()
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'value' => round((float) $r->value, 2)])->all();

        return [
            'cpu' => $per('processors', 'processor_usage'),
            'memory' => $per('mempools', 'mempool_perc'),
            'disk' => $per('storage', 'storage_perc'),
            'traffic' => $traffic,
            'latency' => $latency,
        ];
    }

    private function resources(): array
    {
        $avg = fn (string $table, string $value) => $this->scoped(DB::table($table))->selectRaw("avg($value) as avg, max($value) as max, count(*) as n")->first();
        $limit = fn (string $key, int $default) => (int) LibrenmsConfig::get($key, $default);
        $make = function (object $row, int $warn) {
            return $row->n ? ['avg' => round((float) $row->avg, 1), 'max' => round((float) $row->max, 1), 'warn' => $warn, 'crit' => min(100, $warn + 10), 'count' => (int) $row->n] : null;
        };

        return [
            'cpu' => $make($avg('processors', 'processor_usage'), $limit('processor_perc_warn', 80)),
            'memory' => $make($avg('mempools', 'mempool_perc'), $limit('mempool_perc_warn', 90)),
            'disk' => $make($avg('storage', 'storage_perc'), $limit('storage_perc_warn', 80)),
        ];
    }

    private function events(): array
    {
        $events = $this->scoped(DB::table('eventlog')->leftJoin('devices', 'devices.device_id', '=', 'eventlog.device_id'), 'eventlog.device_id')
            ->orderByDesc('event_id')->limit(60)
            ->select('eventlog.event_id', 'eventlog.device_id', 'eventlog.datetime', 'eventlog.message', 'eventlog.type', 'eventlog.severity', 'devices.hostname', 'devices.sysName', 'devices.display')->get()
            ->map(fn ($e) => [
                'id' => 'e' . $e->event_id, 'source' => 'event', 'device_id' => $e->device_id, 'device' => $e->hostname ? self::name($e) : '',
                'time' => strtotime((string) $e->datetime) ?: null, 'type' => (string) $e->type, 'message' => mb_substr((string) $e->message, 0, 300),
                'severity' => (int) $e->severity,
            ]);

        $syslog = $this->scoped(DB::table('syslog')->leftJoin('devices', 'devices.device_id', '=', 'syslog.device_id'), 'syslog.device_id')
            ->orderByDesc('seq')->limit(40)
            ->select('syslog.seq', 'syslog.device_id', 'syslog.timestamp', 'syslog.msg', 'syslog.program', 'syslog.level', 'devices.hostname', 'devices.sysName', 'devices.display')->get()
            ->map(fn ($e) => [
                'id' => 's' . $e->seq, 'source' => 'syslog', 'device_id' => $e->device_id, 'device' => $e->hostname ? self::name($e) : '',
                'time' => strtotime((string) $e->timestamp) ?: null, 'type' => 'syslog ' . $e->program, 'message' => mb_substr((string) $e->msg, 0, 300),
                'severity' => (int) $e->level,
            ]);

        return $events->concat($syslog)->sortByDesc('time')->values()->take(80)->all();
    }

    private function availability(): ?array
    {
        $name = 'coalesce(nullif(devices.display, \'\'), nullif(devices.sysName, \'\'), devices.hostname)';
        $rows = $this->scoped(DB::table('availability')->join('devices', 'devices.device_id', '=', 'availability.device_id'), 'availability.device_id')
            ->where('devices.disabled', 0)->whereIn('duration', [86400, 604800, 2592000])
            ->selectRaw("availability.device_id as id, $name as name, duration, availability_perc as value")->get();
        if ($rows->isEmpty()) {
            return null;
        }

        $devices = [];
        foreach ($rows as $r) {
            $devices[$r->id] ??= ['id' => $r->id, 'name' => $r->name];
            $devices[$r->id][['86400' => 'day', '604800' => 'week', '2592000' => 'month'][(string) $r->duration]] = round((float) $r->value, 3);
        }
        $devices = array_values($devices);
        usort($devices, fn ($a, $b) => ($a['day'] ?? 100) <=> ($b['day'] ?? 100));

        // outage minutes per day for the last 30 days
        $from = strtotime('today') - 29 * 86400;
        $days = array_fill(0, 30, 0);
        $outages = $this->scoped(DB::table('device_outages'))
            ->where(fn ($q) => $q->whereNull('up_again')->orWhere('up_again', '>=', $from))->select('going_down', 'up_again')->limit(50000)->get();
        foreach ($outages as $o) {
            $start = max($from, (int) $o->going_down);
            $end = min($this->now, $o->up_again ? (int) $o->up_again : $this->now);
            for ($t = $start; $t < $end;) {
                $day = intdiv($t - $from, 86400);
                $dayEnd = $from + ($day + 1) * 86400;
                if ($day >= 0 && $day < 30) {
                    $days[$day] += (min($end, $dayEnd) - $t) / 60;
                }
                $t = $dayEnd;
            }
        }

        $values = array_filter(array_column($devices, 'day'), fn ($v) => $v !== null);

        return [
            'average' => $values ? round(array_sum($values) / count($values), 3) : null,
            'devices' => array_slice($devices, 0, 50),
            'calendar' => array_map(fn ($i) => ['day' => $from + $i * 86400, 'minutes' => (int) round($days[$i])], range(0, 29)),
        ];
    }

    private function groups(): array
    {
        $states = [];
        foreach ($this->devicesQuery()->select('device_id', 'hostname', 'sysName', 'display', 'status', 'disabled', 'ignore')->get() as $d) {
            $states[$d->device_id] = ['id' => $d->device_id, 'name' => self::name($d), 'state' => self::deviceState($d)];
        }
        $alerted = [];
        foreach ($this->activeAlerts(10000) as $a) {
            $alerted[$a->device_id] = ($alerted[$a->device_id] ?? 'warning') === 'critical' || $a->severity === 'critical' ? 'critical' : 'warning';
        }
        foreach ($alerted as $id => $sev) {
            if (isset($states[$id]) && $states[$id]['state'] === 'up') {
                $states[$id]['state'] = $sev;
            }
        }

        $groups = [];
        $members = DB::table('device_group_device')->get()->groupBy('device_group_id');
        foreach (DB::table('device_groups')->orderBy('name')->get() as $g) {
            $devices = [];
            foreach ($members[$g->id] ?? [] as $m) {
                if (isset($states[$m->device_id])) {
                    $devices[] = $states[$m->device_id];
                }
            }
            if ($devices) {
                $groups[] = ['id' => $g->id, 'name' => $g->name, 'devices' => array_slice($devices, 0, 200), 'count' => count($devices)];
            }
        }

        return ['groups' => $groups, 'kind' => 'groups'];
    }

    private function schedule(): array
    {
        $rows = DB::table('alert_schedule')->orderBy('start')->limit(100)->get();
        $weekEnd = $this->now + 7 * 86400;
        $out = [];
        foreach ($rows as $s) {
            $start = strtotime((string) $s->start);
            $end = strtotime((string) $s->end);
            if (! $s->recurring && ($end < $this->now || $start > $weekEnd)) {
                continue;
            }
            $out[] = [
                'title' => (string) $s->title,
                'start' => $start ?: null,
                'end' => $end ?: null,
                'recurring' => (bool) $s->recurring,
                'days' => $s->recurring ? (string) $s->recurring_day : null,
                'active' => $start <= $this->now && $end >= $this->now,
            ];
        }

        return $out;
    }

    private function sensors(): array
    {
        $name = 'coalesce(nullif(devices.display, \'\'), nullif(devices.sysName, \'\'), devices.hostname)';

        return $this->scoped(DB::table('sensors')->join('devices', 'devices.device_id', '=', 'sensors.device_id'), 'sensors.device_id')
            ->where('sensor_deleted', 0)
            ->selectRaw("sensor_id as id, sensors.device_id, $name as device, sensor_class as class, sensor_descr as name, sensor_current as value, sensor_limit as high, sensor_limit_warn as high_warn, sensor_limit_low as low, sensor_limit_low_warn as low_warn")
            ->orderByRaw('((sensor_limit is not null and sensor_current > sensor_limit) or (sensor_limit_low is not null and sensor_current < sensor_limit_low)) desc')
            ->orderByRaw('((sensor_limit_warn is not null and sensor_current > sensor_limit_warn) or (sensor_limit_low_warn is not null and sensor_current < sensor_limit_low_warn)) desc')
            ->limit(60)->get()
            ->map(fn ($s) => (array) $s)->all();
    }

    private function system(): array
    {
        $lastPolled = $this->devicesQuery()->where('disabled', 0)->max('last_polled');
        $lastDiscovered = $this->devicesQuery()->where('disabled', 0)->max('last_discovered');

        return [
            ['label' => 'version', 'value' => 'Ahuva NMS ' . Version::get()->name()],
            ['label' => 'devices', 'value' => $this->devicesQuery()->count()],
            ['label' => 'ports', 'value' => $this->scoped(DB::table('ports'))->where('deleted', 0)->count()],
            ['label' => 'last_poll', 'value' => $lastPolled ? strtotime((string) $lastPolled) : null, 'kind' => 'time'],
            ['label' => 'last_discovery', 'value' => $lastDiscovered ? strtotime((string) $lastDiscovered) : null, 'kind' => 'time'],
            ['label' => 'pollers', 'value' => DB::table('poller_cluster')->count() ?: DB::table('pollers')->count()],
            ['label' => 'interval', 'value' => self::pollInterval(), 'kind' => 'seconds'],
        ];
    }

    private function panel(): ?array
    {
        $device = $this->scoped(DB::table('ports')->join('devices', 'devices.device_id', '=', 'ports.device_id'), 'ports.device_id')
            ->where('ports.deleted', 0)->where('devices.disabled', 0)
            ->selectRaw('ports.device_id, count(*) as n')->groupBy('ports.device_id')->orderByDesc('n')->first();
        if (! $device) {
            return null;
        }

        $d = DB::table('devices')->where('device_id', $device->device_id)->first();
        $poe = DB::table('ports_poe')->join('ports', 'ports.port_id', '=', 'ports_poe.port_id')->where('ports.device_id', $device->device_id)
            ->where(fn ($q) => $q->where('ports_poe.consumption', '>', 0)->orWhere('ports_poe.status', 'like', '%deliver%'))->pluck('ports_poe.port_id')->flip()->all();
        $neighbours = DB::table('links')->where('local_device_id', $device->device_id)->pluck('remote_hostname', 'local_port_id')->all();
        $ports = DB::table('ports')->where('device_id', $device->device_id)->where('deleted', 0)
            ->orderBy('ifIndex')->limit(96)
            ->select('port_id', 'ifIndex', 'ifName', 'ifAlias', 'ifOperStatus', 'ifAdminStatus', 'ifSpeed', 'ifInErrors_delta', 'ifOutErrors_delta', 'ifType')->get()
            ->map(function ($p) use ($poe, $neighbours) {
                $state = $p->ifAdminStatus === 'down' ? 'disabled' : ($p->ifOperStatus === 'up' ? 'up' : 'down');
                if ($state === 'up' && ((int) $p->ifInErrors_delta + (int) $p->ifOutErrors_delta) > 0) {
                    $state = 'error';
                }

                return [
                    'id' => $p->port_id, 'name' => (string) ($p->ifName ?: $p->ifIndex), 'alias' => (string) $p->ifAlias, 'state' => $state,
                    'speed' => (int) $p->ifSpeed, 'poe' => isset($poe[$p->port_id]),
                    'neighbour' => $neighbours[$p->port_id] ?? null,
                ];
            })->all();

        return ['device_id' => $d->device_id, 'device' => self::name($d), 'ports' => $ports];
    }

    /** service level rows: share that is fine now, with the main causes */
    private function levels(): array
    {
        $summary = $this->summary();
        $rows = [];
        $add = function (string $metric, int $good, int $total, array $causes, ?array $spark = null) use (&$rows) {
            $rows[] = ['metric' => $metric, 'percent' => $total ? round($good / $total * 100, 2) : null, 'good' => $good, 'total' => $total, 'causes' => $causes, 'spark' => $spark];
        };
        $causes = fn (array $counts) => array_values(array_filter(array_map(fn ($k, $v) => ['name' => $k, 'count' => $v], array_keys($counts), $counts), fn ($c) => $c['count'] > 0));

        $d = $summary['devices'];
        $active = $d['up'] + $d['down'];
        $availability = $this->availability();
        $rows[] = ['metric' => 'availability', 'percent' => $availability['average'] ?? null, 'good' => null, 'total' => null,
            'causes' => array_map(fn ($x) => ['name' => $x['name'], 'count' => round(100 - ($x['day'] ?? 100), 3)], array_filter(array_slice($availability['devices'] ?? [], 0, 5), fn ($x) => ($x['day'] ?? 100) < 100)), 'spark' => null];
        $add('devices_up', $d['up'], $active, $causes(['down' => $d['down']]));
        $p = $summary['ports'];
        $add('ports_up', $p['up'], $p['up'] + $p['down'], $causes(['down' => $p['down']]));

        $alerted = count(array_unique(array_column($this->activeAlerts(10000), 'device_id')));
        $history = $this->history();
        $add('alert_free', max(0, $active - $alerted), $active, $causes(['critical' => $summary['alerts']['critical'], 'warning' => $summary['alerts']['warning']]),
            array_map(fn ($pt) => $pt['score'], $history['points']));
        $s = $summary['services'];
        $add('services_ok', $s['ok'], $s['total'], $causes(['warning' => $s['warning'], 'critical' => $s['critical']]));
        $add('sensors_ok', $summary['sensors']['total'] - $summary['sensors']['alerting'], $summary['sensors']['total'], $causes(['over limit' => $summary['sensors']['alerting']]));
        $polled = $this->devicesQuery()->where('disabled', 0)->where('ignore', 0)->where('last_polled', '>=', date('Y-m-d H:i:s', $this->now - 2 * self::pollInterval()))->count();
        $add('polled', $polled, $active, $causes(['late' => max(0, $active - $polled)]));

        return $rows;
    }

    private function endpoints(): ?array
    {
        $query = fn () => $this->scoped(DB::table('ahuva_endpoints'));
        $total = $query()->count();
        if ($total === 0) {
            return null;
        }

        $types = $query()->selectRaw("coalesce(nullif(device_type, ''), 'unknown') as type, count(*) as n")->groupBy('type')->orderByDesc('n')->pluck('n', 'type')->all();
        $active = $query()->where('last_seen', '>=', date('Y-m-d H:i:s', $this->now - 3600))->count();

        // known end devices per day over 30 days, with new ones and moves as marks
        $from = strtotime('today') - 29 * 86400;
        $before = $query()->where('first_seen', '<', date('Y-m-d H:i:s', $from))->count();
        $new = $query()->where('first_seen', '>=', date('Y-m-d H:i:s', $from))->selectRaw('date(first_seen) as d, count(*) as n')->groupBy('d')->pluck('n', 'd')->all();
        $moves = $query()->whereNotNull('last_moved_at')->where('last_moved_at', '>=', date('Y-m-d H:i:s', $from))->selectRaw('date(last_moved_at) as d, count(*) as n')->groupBy('d')->pluck('n', 'd')->all();
        $series = [];
        $count = $before;
        for ($i = 0; $i < 30; $i++) {
            $day = date('Y-m-d', $from + $i * 86400);
            $count += (int) ($new[$day] ?? 0);
            $series[] = ['t' => $from + $i * 86400, 'count' => $count, 'new' => (int) ($new[$day] ?? 0), 'moves' => (int) ($moves[$day] ?? 0)];
        }

        return ['total' => $total, 'active' => $active, 'types' => $types, 'days' => $series];
    }

    private function apps(): ?array
    {
        $apps = $this->scoped(DB::table('applications'))->where('deleted_at', null)
            ->selectRaw('app_type, count(*) as n, sum(app_state = \'OK\') as ok')->groupBy('app_type')->orderByDesc('n')->get();

        return $apps->isEmpty() ? null : $apps->map(fn ($a) => ['name' => $a->app_type, 'count' => (int) $a->n, 'ok' => (int) $a->ok])->all();
    }

    /** topology changes from the stored snapshots, newest first */
    private function changes(): ?array
    {
        if ($this->deviceIds !== null) {
            return null; // snapshots cover the whole network
        }
        $rows = DB::table('ahuva_topology_snapshots')->orderByDesc('taken_at')->limit(21)->select('id', 'taken_at', 'node_count', 'edge_count', 'endpoint_count')->get()->values();
        if ($rows->count() < 1) {
            return null;
        }

        $out = [];
        foreach ($rows as $i => $s) {
            $prev = $rows[$i + 1] ?? null;
            $out[] = [
                'id' => $s->id, 'time' => strtotime((string) $s->taken_at) ?: null,
                'nodes' => (int) $s->node_count, 'links' => (int) $s->edge_count, 'endpoints' => (int) $s->endpoint_count,
                'nodes_change' => $prev ? (int) $s->node_count - (int) $prev->node_count : null,
                'links_change' => $prev ? (int) $s->edge_count - (int) $prev->edge_count : null,
            ];
        }

        return array_slice($out, 0, 20);
    }

    /** problem types with the number of devices affected (alerts by rule, network issues by type) */
    private function issues(): array
    {
        $types = [];
        foreach ($this->activeAlerts(10000) as $a) {
            $types['alert:' . $a->rule] ??= ['name' => $a->rule, 'source' => 'alert', 'severity' => $a->severity, 'devices' => []];
            $types['alert:' . $a->rule]['devices'][$a->device_id] = true;
        }
        $rows = $this->scoped(DB::table('ahuva_network_issues'))->whereNull('resolved_at')->select('type', 'severity', 'device_id')->get();
        foreach ($rows as $r) {
            $types['issue:' . $r->type] ??= ['name' => $r->type, 'source' => 'issue', 'severity' => $r->severity, 'devices' => []];
            $types['issue:' . $r->type]['devices'][(int) $r->device_id] = true;
            if ($r->severity === 'critical') {
                $types['issue:' . $r->type]['severity'] = 'critical';
            }
        }

        // change: newly opened in the range
        $since = date('Y-m-d H:i:s', $this->now - $this->range);
        $newIssues = $this->scoped(DB::table('ahuva_network_issues'))->where('first_seen', '>=', $since)->selectRaw('type, count(*) as n')->groupBy('type')->pluck('n', 'type')->all();

        $out = array_map(fn ($k, $t) => [
            'name' => $t['name'], 'source' => $t['source'], 'severity' => $t['severity'], 'affected' => count($t['devices']),
            'new' => $t['source'] === 'issue' ? (int) ($newIssues[$t['name']] ?? 0) : null,
        ], array_keys($types), $types);
        usort($out, fn ($a, $b) => $b['affected'] <=> $a['affected']);

        return array_slice($out, 0, 10);
    }

    /** every device with its state, type and site, for tiles, honeycomb and sunburst */
    private function devices(): array
    {
        $alerted = [];
        foreach ($this->activeAlerts(10000) as $a) {
            $alerted[$a->device_id] = ($alerted[$a->device_id] ?? null) === 'critical' || $a->severity === 'critical' ? 'critical' : 'warning';
        }

        return $this->devicesQuery()->leftJoin('locations', 'locations.id', '=', 'devices.location_id')
            ->leftJoin('device_stats', 'device_stats.device_id', '=', 'devices.device_id')
            ->select('devices.device_id', 'devices.hostname', 'devices.sysName', 'devices.display', 'devices.type', 'devices.os', 'devices.status', 'devices.disabled', 'devices.ignore', 'device_stats.ping_rtt_last', 'device_stats.ping_loss_last', 'locations.location')
            ->orderBy('devices.hostname')->limit(2000)->get()
            ->map(function ($d) use ($alerted) {
                $state = self::deviceState($d);
                if ($state === 'up' && isset($alerted[$d->device_id])) {
                    $state = $alerted[$d->device_id];
                }

                return ['id' => $d->device_id, 'name' => self::name($d), 'type' => (string) $d->type, 'category' => self::category($d->type), 'os' => (string) $d->os,
                    'site' => (string) $d->location, 'state' => $state, 'latency' => $d->ping_rtt_last !== null ? (float) $d->ping_rtt_last : null,
                    'loss' => $d->ping_loss_last !== null ? (float) $d->ping_loss_last : null];
            })->all();
    }
}
