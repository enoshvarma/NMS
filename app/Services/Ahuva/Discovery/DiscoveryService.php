<?php

/**
 * DiscoveryService.php
 *
 * Finds devices on the network and recommends which ones to add to
 * monitoring.
 *
 *  - Passive: hosts in the ARP tables of monitored routers and switches, and
 *    LLDP/CDP neighbours that are not monitored yet. Sends nothing.
 *  - Active (safe scan): only inside the networks the administrator allowed,
 *    never in excluded networks, at most `max_hosts` addresses per scan, ping
 *    at a limited rate, SNMP with the saved credentials, a short list of TCP
 *    ports (connect and close only), the web page title, NetBIOS name and
 *    reverse DNS. Read only: nothing is ever configured on a device.
 *
 * Every host gets a device type (see DeviceClassifier) and a recommendation:
 * add with SNMP, add with ping only, enable SNMP first, or just track it as an
 * end device. Hosts are only added when someone presses Add, unless auto add
 * is switched on.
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

namespace App\Services\Ahuva\Discovery;

use App\Actions\Device\AddFoundDeviceResult;
use App\Jobs\AddScannedHost;
use App\Models\AhuvaDiscoveredHost;
use App\Models\AhuvaEndpoint;
use App\Models\AhuvaScanRun;
use App\Models\Device;
use App\Services\Ahuva\AhuvaSettings;
use App\Services\Ahuva\Fingerprint\DeviceClassifier;
use App\Services\Ahuva\Fingerprint\DeviceType;
use App\Services\Ahuva\Fingerprint\Evidence;
use App\Services\Ahuva\Scan\HttpBanner;
use App\Services\Ahuva\Scan\NetbiosProbe;
use App\Services\Ahuva\Scan\PingSweep;
use App\Services\Ahuva\Scan\ReverseDns;
use App\Services\Ahuva\Scan\TcpProbe;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LibreNMS\Data\Source\Snmp\NetSnmpOptions;
use LibreNMS\Data\Source\Snmp\SnmpQueryOptions;
use LibreNMS\Enum\DeviceAddOutcome;
use LibreNMS\Scan\ScanOptions;
use LibreNMS\Scan\SnmpProbe;
use LibreNMS\Util\IP;
use LibreNMS\Util\Mac;
use Symfony\Component\Process\Process;

class DiscoveryService
{
    private const int BATCH = 256;

    /** @var array<string, int>|null ip/hostname => device_id */
    private ?array $known = null;

    /** @var array<int, mixed>|null [secretId, SnmpConfig] pairs */
    private ?array $snmpConfigs = null;

    /** @var IP[]|null */
    private ?array $excluded = null;

    public function __construct(
        private readonly AhuvaSettings $settings,
        private readonly DeviceClassifier $classifier,
    ) {
    }

    /**
     * Record hosts learned from ARP tables and LLDP/CDP neighbours.
     *
     * @return int new hosts
     */
    public function collectPassive(): int
    {
        $now = now();
        $new = 0;
        $networks = $this->settings->networks();

        // ARP: only addresses inside the allowed networks become discovery candidates (all ARP hosts are end devices anyway)
        if ($networks !== []) {
            $seen = [];
            foreach (DB::table('ipv4_mac')->select(['ipv4_address', 'mac_address', 'device_id', 'port_id'])->cursor() as $row) {
                $ip = (string) $row->ipv4_address;
                if (isset($seen[$ip]) || ! $this->isScannable($ip, $networks)) {
                    continue;
                }
                $seen[$ip] = true;
                $host = AhuvaDiscoveredHost::firstOrNew(['address' => $ip]);
                $new += $host->exists ? 0 : 1;
                $host->ip_address = $ip;
                $mac = strtolower((string) preg_replace('/[^0-9a-fA-F]/', '', (string) $row->mac_address));
                if (strlen($mac) === 12) {
                    $host->mac_address = $mac;
                    $host->vendor = Mac::parse($mac)->vendor() ?: $host->vendor;
                }
                $host->addSource('arp');
                $host->first_seen ??= $now;
                $host->last_seen = $now;
                $this->applyKnown($host);
                $this->classifyAndRecommend($host);
                $host->save();
            }
        }

        // LLDP/CDP neighbours that are not monitored yet
        $links = DB::table('links')
            ->leftJoin('devices', 'devices.device_id', '=', 'links.local_device_id')
            ->leftJoin('ports', 'ports.port_id', '=', 'links.local_port_id')
            ->where('links.active', 1)
            ->where(fn ($q) => $q->whereNull('links.remote_device_id')->orWhere('links.remote_device_id', 0))
            ->whereNotNull('links.remote_hostname')
            ->select(['links.remote_hostname', 'links.remote_platform', 'links.remote_version', 'links.remote_port', 'links.protocol', 'devices.sysName', 'devices.hostname', 'ports.ifName'])
            ->get();

        foreach ($links as $link) {
            $name = trim((string) $link->remote_hostname);
            if ($name === '') {
                continue;
            }
            $lldpAddress = 'lldp:' . mb_strtolower(mb_substr($name, 0, 120));
            $ip = $this->neighbourIp($name, (string) $link->remote_port);
            $address = $ip ?? $lldpAddress;

            $host = AhuvaDiscoveredHost::query()->where('address', $address)->first();
            if ($ip !== null) {
                // the neighbour was first known by name only: keep that row (and its status) under the address
                $byName = AhuvaDiscoveredHost::query()->where('address', $lldpAddress)->first();
                if ($byName !== null && $host === null) {
                    $byName->address = $ip;
                    $host = $byName;
                } elseif ($byName !== null) {
                    $byName->delete();
                }
            }
            $host ??= new AhuvaDiscoveredHost(['address' => $address]);
            $new += $host->exists ? 0 : 1;
            $host->ip_address = $ip ?? $host->ip_address;
            if (! IP::isValid($name)) {
                $host->hostname ??= $name;
            }
            $host->addSource(strtolower((string) $link->protocol) ?: 'lldp');
            $theirs = array_filter([$link->remote_port ? 'their port ' . $link->remote_port : null, $link->remote_platform ?: null]);
            $host->seen_via = mb_substr(trim(sprintf('%s neighbour on %s %s', strtoupper((string) $link->protocol ?: 'lldp'), $link->sysName ?: $link->hostname, $link->ifName)) . ($theirs ? ' (' . implode(', ', $theirs) . ')' : ''), 0, 255);
            $host->first_seen ??= $now;
            $host->last_seen = $now;
            $this->applyKnown($host);
            $this->classifyAndRecommend($host, trim($link->remote_platform . ' ' . $link->remote_version));
            $host->save();
        }

        return $new;
    }

    /**
     * The IP address of an LLDP/CDP neighbour: its name if that is an address, the ARP entry of the MAC
     * address it uses as port ID, or a host already found under the same name.
     */
    private function neighbourIp(string $name, string $remotePort): ?string
    {
        if (IP::isValid($name)) {
            return $name;
        }

        $mac = Mac::parse($remotePort);
        if ($mac->isValid()) {
            $ip = DB::table('ipv4_mac')->where('mac_address', $mac->hex())->orderByDesc('id')->value('ipv4_address');
            if ($ip) {
                return (string) $ip;
            }
        }

        $ip = AhuvaDiscoveredHost::query()
            ->whereNotNull('ip_address')
            ->where(fn ($q) => $q->where('hostname', $name)->orWhere('sys_name', $name)->orWhere('netbios_name', $name))
            ->value('ip_address');

        return $ip ? (string) $ip : null;
    }

    /**
     * Addresses a scan of the allowed networks would probe, capped at max_hosts.
     *
     * @param  IP[]|null  $networks
     * @return string[]
     */
    public function targets(?array $networks = null): array
    {
        $networks ??= $this->settings->networks();
        $excluded = $this->settings->excluded();
        $max = $this->settings->maxHosts();
        $targets = [];

        foreach ($networks as $network) {
            if ($network->getFamily() !== 'ipv4') {
                continue; // IPv6 networks are far too large to sweep
            }
            // the iterator already leaves out the network and broadcast addresses
            foreach ($network as $ip) {
                $ip = (string) $ip;
                if ($excluded !== [] && IP::parse($ip)->inNetworks($excluded)) {
                    continue;
                }
                $targets[$ip] = true;
                if (count($targets) >= $max) {
                    break 2;
                }
            }
        }

        return array_keys($targets);
    }

    /**
     * Safe active scan of the allowed networks, updating the run as it goes for the live progress view.
     *
     * @param  IP[]|null  $networks
     */
    public function scan(AhuvaScanRun $run, ?array $networks = null): void
    {
        $networks ??= $this->settings->networks();
        if ($networks === []) {
            $run->update(['status' => 'failed', 'message' => 'No networks are allowed for scanning. Add them in Discovery settings.', 'finished_at' => now()]);

            return;
        }

        $targets = $this->targets($networks);
        $arp = $this->arpMacs();
        $run->update(['targets' => count($targets), 'networks' => array_map('strval', $networks)]);

        $ping = new PingSweep($this->settings->pingIntervalMs(), 500, 1);
        $tcp = new TcpProbe(700, max(8, $this->settings->concurrency() * 2));

        foreach (array_chunk($targets, self::BATCH) as $batch) {
            $alive = array_keys(array_filter($ping->sweep($batch)));
            // hosts in an ARP table exist even when they drop ping
            $present = array_values(array_unique(array_merge($alive, array_values(array_intersect($batch, array_keys($arp))))));

            $snmp = $this->probeSnmp($present);
            $ports = $this->settings->tcpProbes() ? $tcp->scan($present) : [];
            $web = $this->webTitles($ports);
            $ttls = $ping->ttls($alive, $this->settings->concurrency());
            $netbiosTargets = array_values(array_filter($present, fn ($ip) => array_intersect($ports[$ip] ?? [], [139, 445]) !== [] || (($ttls[$ip] ?? 0) > 64 && ($ttls[$ip] ?? 0) <= 128)));
            $netbios = (new NetbiosProbe)->names($netbiosTargets);
            $names = (new ReverseDns($this->settings->concurrency()))->lookup($present);

            $newHosts = 0;
            foreach ($present as $ip) {
                $host = AhuvaDiscoveredHost::firstOrNew(['address' => $ip]);
                $newHosts += $host->exists ? 0 : 1;
                $now = now();
                $host->fill([
                    'ip_address' => $ip,
                    'ping_alive' => in_array($ip, $alive, true),
                    'ttl' => $ttls[$ip] ?? $host->ttl,
                    'open_ports' => $this->settings->tcpProbes() ? ($ports[$ip] ?? []) : $host->open_ports,
                    'http_title' => $web[$ip]['title'] ?? $host->http_title,
                    'http_server' => $web[$ip]['server'] ?? $host->http_server,
                    'netbios_name' => $netbios[$ip] ?? $host->netbios_name,
                    'hostname' => $names[$ip] ?? $host->hostname,
                    'last_scanned_at' => $now,
                    'last_seen' => $now,
                ]);
                $host->first_seen ??= $now;
                if (isset($arp[$ip])) {
                    $host->mac_address = $arp[$ip];
                    $host->vendor = Mac::parse($arp[$ip])->vendor() ?: $host->vendor;
                }
                if (isset($snmp[$ip])) {
                    $host->fill($snmp[$ip]);
                } else {
                    $host->snmp_secret_id = null;
                    $host->snmp_version = null;
                }
                $host->addSource('scan');
                $this->applyKnown($host);
                $this->classifyAndRecommend($host);
                $host->save();
                $this->enrichEndpoint($host);
            }

            $run->increment('scanned', count($batch));
            $run->increment('alive', count($present));
            $run->increment('snmp', count($snmp));
            $run->increment('new_hosts', $newHosts);
        }

        if ($this->settings->autoAdd()) {
            foreach (AhuvaDiscoveredHost::query()->where('status', 'new')->where('recommendation', 'add')->get() as $host) {
                $this->add($host);
            }
        }

        $run->update(['status' => 'finished', 'finished_at' => now(), 'message' => null]);
    }

    /**
     * Add a discovered host to monitoring, with SNMP when it answered, otherwise ping only.
     */
    public function add(AhuvaDiscoveredHost $host, bool $pingOnly = false): AddFoundDeviceResult
    {
        if (! $host->ip_address) {
            return new AddFoundDeviceResult(DeviceAddOutcome::Error, 'This host has no IP address yet. Scan its network first.');
        }

        $secretId = $pingOnly ? null : $host->snmp_secret_id;

        try {
            /** @var AddFoundDeviceResult $result */
            $result = Bus::dispatchNow(new AddScannedHost(
                ip: $host->ip_address,
                snmpSecretId: $secretId,
                pingable: $host->ping_alive !== false,
                snmpVersion: $secretId === null ? null : $host->snmp_version,
            ));
        } catch (\Throwable $e) {
            Log::error("Ahuva NMS discovery could not add $host->ip_address: " . $e->getMessage());

            return new AddFoundDeviceResult(DeviceAddOutcome::Error, $e->getMessage());
        }

        if ($result->added()) {
            $host->status = 'added';
            $host->device_id = $result->device?->device_id;
            $host->recommendation = 'none';
            $host->recommendation_reason = 'Added to monitoring';
            $host->save();
        } elseif ($result->outcome === DeviceAddOutcome::Known) {
            $host->status = 'known';
            $host->device_id = $result->device->device_id
                ?? Device::query()->where('hostname', $host->ip_address)->orWhere('hostname', $host->hostname ?: '-')->value('device_id')
                ?? $host->device_id;
            $host->recommendation = 'none';
            $host->recommendation_reason = 'Already monitored';
            $host->save();
        }

        return $result;
    }

    /**
     * Identify the host and decide what to recommend.
     */
    public function classifyAndRecommend(AhuvaDiscoveredHost $host, ?string $lldpPlatform = null): void
    {
        $classification = $this->classifier->classify(new Evidence(
            mac: $host->mac_address,
            vendor: $host->vendor,
            hostname: $host->hostname ?: $host->sys_name,
            ttl: $host->ttl,
            openPorts: (array) ($host->open_ports ?? []),
            httpTitle: $host->http_title,
            httpServer: $host->http_server,
            snmpSysDescr: $host->sys_descr,
            snmpSysObjectId: $host->sys_object_id,
            lldpPlatform: $lldpPlatform,
            netbiosName: $host->netbios_name,
        ));

        $host->device_type = $classification->type->value;
        $host->type_confidence = $classification->confidence;
        $host->type_reasons = $classification->reasons;
        $host->brand = $classification->brand;

        [$host->recommendation, $host->recommendation_reason] = $this->recommend($host, $classification->type);
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function recommend(AhuvaDiscoveredHost $host, DeviceType $type): array
    {
        if (in_array($host->status, ['added', 'known'], true)) {
            return ['none', 'Already monitored'];
        }

        $what = $type->label() . ($host->brand ? " ($host->brand)" : '');

        if ($host->snmp_secret_id !== null) {
            return ['add', "SNMP answers ($host->snmp_version): $what. Add it to monitor ports, traffic and health."];
        }

        if ($type->isInfrastructure()) {
            return ['needs_snmp', "Looks like a $what but SNMP did not answer. Enable SNMP on it (or add its credentials in Settings), then scan again."];
        }

        if ($type->isMonitorable() && $host->ping_alive) {
            return ['add_ping', "$what without SNMP. Add it to watch it with ping (up/down and latency)."];
        }

        if ($type === DeviceType::Unknown && $host->ping_alive === null && $host->ip_address === null) {
            return ['none', 'Seen as a neighbour; its IP address is not known yet.'];
        }

        return ['track', "$what. It does not need to be monitored; End devices lists it, with its switch port, once the switch it is plugged into is monitored."];
    }

    /**
     * SNMP with the saved credentials (the same ones the first run wizard and device add use).
     *
     * @param  string[]  $ips
     * @return array<string, array<string, mixed>> ip => attributes
     */
    private function probeSnmp(array $ips): array
    {
        $configs = $this->snmpConfigs ??= ScanOptions::defaultSnmpConfigs();
        if ($configs === [] || $ips === []) {
            return [];
        }

        $results = [];
        foreach (array_chunk($ips, $this->settings->concurrency()) as $chunk) {
            $probes = [];
            foreach ($chunk as $ip) {
                $probes[$ip] = new SnmpProbe($ip, $configs);
            }
            $deadline = microtime(true) + 20;
            while ($probes !== [] && microtime(true) < $deadline) {
                foreach ($probes as $ip => $probe) {
                    if ($probe->settled()) {
                        if ($probe->secretId() !== null) {
                            $results[$ip] = ['snmp_secret_id' => $probe->secretId(), 'snmp_version' => $probe->version()];
                        }
                        unset($probes[$ip]);
                    }
                }
                usleep(20000);
            }
        }

        foreach ($results as $ip => $attributes) {
            $results[$ip] = array_merge($attributes, $this->systemInfo($ip, (int) $attributes['snmp_secret_id']));
        }

        return $results;
    }

    /**
     * sysObjectID, sysName and sysDescr with the credential that answered.
     *
     * @return array<string, string|null>
     */
    private function systemInfo(string $ip, int $secretId): array
    {
        foreach ($this->snmpConfigs ?? [] as [$id, $config]) {
            if ((int) $id !== $secretId) {
                continue;
            }
            $cli = (new NetSnmpOptions)->buildCli('snmpget', $ip, ['SNMPv2-MIB::sysObjectID.0', 'SNMPv2-MIB::sysName.0', 'SNMPv2-MIB::sysDescr.0'], $config, SnmpQueryOptions::quickPrint());
            $process = new Process($cli);
            $process->setTimeout(10);
            $process->run();
            $values = self::parseSnmpGet($process->getOutput());

            return [
                'sys_object_id' => isset($values['sysObjectID']) ? mb_substr(ltrim(str_replace(['SNMPv2-SMI::enterprises.', 'iso.3.6.1.4.1.'], '1.3.6.1.4.1.', $values['sysObjectID']), '.'), 0, 255) : null,
                'sys_name' => isset($values['sysName']) ? mb_substr($values['sysName'], 0, 255) : null,
                'sys_descr' => isset($values['sysDescr']) ? mb_substr($values['sysDescr'], 0, 2000) : null,
            ];
        }

        return [];
    }

    /**
     * Read snmpget output ("SNMPv2-MIB::sysName.0 = value", values may span lines) into name => value.
     *
     * @return array<string, string>
     */
    public static function parseSnmpGet(string $output): array
    {
        $values = [];
        $current = null;
        foreach (preg_split('/\R/', trim($output)) ?: [] as $line) {
            if (preg_match('/^(?:[\w-]+::)?(\w+)(?:\.\d+)*\s+=\s+(.*)$/', $line, $m)) {
                $current = $m[1];
                $values[$current] = $m[2];
            } elseif ($current !== null) {
                $values[$current] .= "\n" . $line;
            }
        }

        $clean = [];
        foreach ($values as $name => $value) {
            $value = trim((string) preg_replace('/^(STRING|OID|Hex-STRING|INTEGER|Timeticks):\s*/', '', trim($value)), ' "');
            if ($value !== '' && ! preg_match('/^No Such (Object|Instance)/i', $value)) {
                $clean[$name] = $value;
            }
        }

        return $clean;
    }

    /**
     * @param  array<string, int[]>  $ports
     * @return array<string, array{title: ?string, server: ?string, status: int}>
     */
    private function webTitles(array $ports): array
    {
        $targets = [];
        foreach ($ports as $ip => $open) {
            if (in_array(80, $open, true)) {
                $targets[$ip] = "http://$ip/";
            } elseif (in_array(443, $open, true)) {
                $targets[$ip] = "https://$ip/";
            } elseif (in_array(8080, $open, true)) {
                $targets[$ip] = "http://$ip:8080/";
            }
        }

        return (new HttpBanner(4, max(4, $this->settings->concurrency() / 2)))->fetch($targets);
    }

    /**
     * Share what the scan learned with the end device inventory.
     */
    private function enrichEndpoint(AhuvaDiscoveredHost $host): void
    {
        if (! $host->mac_address) {
            return;
        }

        $endpoint = AhuvaEndpoint::firstWhere('mac_address', $host->mac_address);
        if ($endpoint === null) {
            return;
        }

        $endpoint->fill([
            'ip_address' => $host->ip_address ?: $endpoint->ip_address,
            'hostname' => $host->hostname ?: $endpoint->hostname,
            'netbios_name' => $host->netbios_name ?: $endpoint->netbios_name,
            'ttl' => $host->ttl ?? $endpoint->ttl,
            'open_ports' => $host->open_ports ?? $endpoint->open_ports,
            'http_title' => $host->http_title ?: $endpoint->http_title,
        ]);
        $endpoint->save();
    }

    /**
     * @return array<string, string> ip => mac
     */
    private function arpMacs(): array
    {
        $macs = [];
        foreach (DB::table('ipv4_mac')->select(['ipv4_address', 'mac_address'])->cursor() as $row) {
            $mac = strtolower((string) preg_replace('/[^0-9a-fA-F]/', '', (string) $row->mac_address));
            if (strlen($mac) === 12) {
                $macs[(string) $row->ipv4_address] = $mac;
            }
        }

        return $macs;
    }

    /**
     * Mark hosts that are already monitored.
     */
    private function applyKnown(AhuvaDiscoveredHost $host): void
    {
        if ($this->known === null) {
            $this->known = [];
            foreach (DB::table('devices')->select(['device_id', 'hostname', 'ip', 'sysName'])->get() as $device) {
                foreach ([$device->hostname, $device->sysName] as $name) {
                    if ($name) {
                        $this->known[mb_strtolower((string) $name)] = (int) $device->device_id;
                    }
                }
                if ($device->ip) {
                    $ip = @inet_ntop((string) $device->ip);
                    if ($ip) {
                        $this->known[$ip] = (int) $device->device_id;
                    }
                }
            }
            foreach (DB::table('ipv4_addresses')->join('ports', 'ports.port_id', '=', 'ipv4_addresses.port_id')->select(['ipv4_addresses.ipv4_address', 'ports.device_id'])->get() as $row) {
                $this->known[(string) $row->ipv4_address] ??= (int) $row->device_id;
            }
        }

        foreach (array_filter([$host->ip_address, $host->hostname ? mb_strtolower($host->hostname) : null, $host->sys_name ? mb_strtolower($host->sys_name) : null]) as $key) {
            if (isset($this->known[$key])) {
                $host->device_id = $this->known[$key];
                if ($host->status !== 'added') {
                    $host->status = 'known';
                }

                return;
            }
        }

        if ($host->status === 'known') {
            $host->status = 'new'; // the device was deleted from monitoring
            $host->device_id = null;
        }
    }

    /**
     * @param  IP[]  $networks
     */
    private function isScannable(string $ip, array $networks): bool
    {
        if (! IP::isValid($ip) || $ip === '0.0.0.0') {
            return false;
        }

        $parsed = IP::parse($ip);
        if (! $parsed->inNetworks($networks)) {
            return false;
        }

        $this->excluded ??= $this->settings->excluded();

        return $this->excluded === [] || ! $parsed->inNetworks($this->excluded);
    }
}
