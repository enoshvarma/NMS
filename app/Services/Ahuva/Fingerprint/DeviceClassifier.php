<?php

/**
 * DeviceClassifier.php
 *
 * Identifies what kind of device a host is (printer, camera, Windows PC,
 * switch, ...) by weighing every piece of evidence: MAC vendor, open ports,
 * IP TTL, web page title, SNMP description, hostname, LLDP platform and, for
 * devices already monitored, their detected OS. Each clue adds weight to the
 * types it points to; the type with the most weight wins, and the reasons are
 * kept so the result can be explained.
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

namespace App\Services\Ahuva\Fingerprint;

final class DeviceClassifier
{
    /** Below this score the device is reported as unknown. */
    private const int MIN_SCORE = 20;

    /**
     * Port => [type value => weight, reason]
     */
    private const array PORT_HINTS = [
        9100 => [['printer' => 45], 'port 9100 (raw printing) is open'],
        515 => [['printer' => 25], 'port 515 (LPD printing) is open'],
        631 => [['printer' => 20, 'computer-linux' => 5, 'computer-mac' => 5], 'port 631 (IPP printing) is open'],
        554 => [['camera' => 40, 'nvr' => 15], 'port 554 (RTSP video) is open'],
        37777 => [['camera' => 15, 'nvr' => 30], 'port 37777 (Dahua video) is open'],
        8000 => [['camera' => 10, 'nvr' => 10], 'port 8000 (Hikvision SDK) is open'],
        5060 => [['ip-phone' => 40], 'port 5060 (SIP) is open'],
        5061 => [['ip-phone' => 30], 'port 5061 (SIP TLS) is open'],
        3389 => [['computer-windows' => 45, 'server' => 10], 'port 3389 (Remote Desktop) is open'],
        445 => [['computer-windows' => 20, 'server' => 10, 'storage' => 10], 'port 445 (file sharing) is open'],
        139 => [['computer-windows' => 10], 'port 139 (NetBIOS) is open'],
        62078 => [['mobile' => 50], 'port 62078 (Apple device sync) is open'],
        548 => [['computer-mac' => 20, 'storage' => 15], 'port 548 (AFP file sharing) is open'],
        5000 => [['storage' => 20], 'port 5000 (NAS web) is open'],
        5001 => [['storage' => 20], 'port 5001 (NAS web TLS) is open'],
        8291 => [['router' => 50], 'port 8291 (MikroTik Winbox) is open'],
        23 => [['switch' => 15, 'router' => 10], 'port 23 (Telnet) is open'],
        4370 => [['access-control' => 45], 'port 4370 (biometric terminal) is open'],
        8728 => [['router' => 30], 'port 8728 (MikroTik API) is open'],
    ];

    /**
     * [regex, [type value => weight], reason] matched against the web page title and Server header.
     */
    private const array HTTP_HINTS = [
        ['/laserjet|officejet|deskjet|hp color|pagewide|designjet|printer|imagerunner|bizhub|workcentre|versalink|aficio|ecosys|taskalfa|mfc-|dcp-|hl-\d|epson|ricoh|kyocera|lexmark|xerox/i', ['printer' => 60], 'web page looks like a printer'],
        ['/\bnvr\b|\bdvr\b|network video recorder|xvr/i', ['nvr' => 60], 'web page looks like a video recorder'],
        ['/hikvision|network camera|ip ?camera|ipcam|web ?service|dahua|axis|webcam|surveillance/i', ['camera' => 55], 'web page looks like an IP camera'],
        ['/fortigate|fortinet|pfsense|opnsense|sophos|sonicwall|palo alto|global ?protect|watchguard|cyberoam/i', ['firewall' => 60], 'web page looks like a firewall'],
        ['/routeros|mikrotik|edgeos|edgerouter|openwrt|luci/i', ['router' => 55], 'web page looks like a router'],
        ['/unifi|omada|ruckus|aruba instant|access point|airos|cambium|ubiquiti/i', ['wireless-ap' => 50], 'web page looks like a wireless system'],
        ['/idrac|integrated lights[- ]out|\bilo\b|\bimm\b|ipmi|bmc|xclarity|esxi|vmware|proxmox|iis|windows server/i', ['server' => 55], 'web page looks like a server'],
        ['/synology|diskstation|qnap|qts|truenas|freenas|netapp|my cloud/i', ['storage' => 60], 'web page looks like a NAS'],
        ['/\bups\b|network management card|smart-ups|powerchute|ups web/i', ['ups' => 60], 'web page looks like a UPS'],
        ['/yealink|polycom|grandstream|cisco ip phone|snom|fanvil|avaya/i', ['ip-phone' => 60], 'web page looks like an IP phone'],
        ['/switch|catalyst|procurve|alliedware|web smart|netgear prosafe|managed switch/i', ['switch' => 45], 'web page looks like a switch'],
        ['/zkteco|biometric|attendance|access control/i', ['access-control' => 55], 'web page looks like an access control terminal'],
    ];

    /**
     * [regex, [type value => weight], reason] matched against the SNMP system description.
     */
    private const array SNMP_HINTS = [
        ['/fortios|fortigate|pan-os|palo alto|sonicos|sonicwall|sophos|cyberoam|adaptive security appliance|cisco asa|pfsense|opnsense|watchguard|check point/i', ['firewall' => 70], 'SNMP description names a firewall OS'],
        ['/routeros|mikrotik|vyos|edgeos|ios xr|ios-xr|junos.*(mx|srx)|vrp.*ar\d|cisco ios.*(isr|asr|c\d{4}r)/i', ['router' => 65], 'SNMP description names a router OS'],
        ['/access point|aironet|air-ap|unifi ap|ruckus|aruba ap|instant ap|cambium|wlc|wireless lan controller/i', ['wireless-ap' => 65], 'SNMP description names a wireless system'],
        ['/laserjet|jetdirect|printer|kyocera|ricoh|brother nc|epson|lexmark|xerox|canon|konica|sharp mx|zebra/i', ['printer' => 70], 'SNMP description names a printer'],
        ['/\bups\b|smart-ups|network management card|eaton|liebert|vertiv|riello|socomec/i', ['ups' => 70], 'SNMP description names a UPS'],
        ['/synology|diskstation|qnap|netapp|truenas|freenas|isilon/i', ['storage' => 70], 'SNMP description names a NAS'],
        ['/camera|ipc|hikvision|dahua|axis|nvr|dvr/i', ['camera' => 60], 'SNMP description names a camera'],
        ['/switch|catalyst|nx-os|nexus|alliedware|procurve|arubaos-cx|comware|junos.*ex\d|ex\d{4}|extremexos|\beos\b|dell networking|edgecore|ios-xe|cisco ios/i', ['switch' => 60], 'SNMP description names a switch OS'],
        ['/vmware esxi|proxmox|hyper-v|windows server|xenserver|xcp-ng/i', ['server' => 65], 'SNMP description names a server OS'],
        ['/windows/i', ['computer-windows' => 45], 'SNMP description says Windows'],
        ['/darwin|macos|mac os/i', ['computer-mac' => 50], 'SNMP description says macOS'],
        ['/linux/i', ['computer-linux' => 35, 'server' => 15], 'SNMP description says Linux'],
    ];

    /**
     * [regex, [type value => weight], reason] matched against the host name (DNS, NetBIOS or SNMP).
     */
    private const array HOSTNAME_HINTS = [
        ['/^(desktop|laptop|win|pc|nb|lt)-|-(pc|laptop|desktop)\b/i', ['computer-windows' => 35], 'host name looks like a Windows PC'],
        ['/iphone|ipad/i', ['mobile' => 50], 'host name looks like an iPhone/iPad'],
        ['/android|galaxy|redmi|oppo|vivo|oneplus|realme|pixel|xiaomi|poco/i', ['mobile' => 45], 'host name looks like a phone'],
        ['/macbook|imac|mac-?mini|mac-?pro|\bmbp\b/i', ['computer-mac' => 45], 'host name looks like a Mac'],
        ['/^brw[0-9a-f]{12}|^npi[0-9a-f]{6}|^hp[0-9a-f]{6}|printer|\bprn\b|copier|\bmfp\b/i', ['printer' => 45], 'host name looks like a printer'],
        ['/\bnvr\b|\bdvr\b|xvr/i', ['nvr' => 45], 'host name looks like a video recorder'],
        ['/\bcam\b|\bcam\d|^cam[-_]|[-_]cam\d*\b|ipcam|\bipc\b|cctv/i', ['camera' => 35], 'host name looks like a camera'],
        ['/\bap\b|wap|unifi|^ap[-_]|[-_]ap\d*$/i', ['wireless-ap' => 30], 'host name looks like an access point'],
        ['/^(sw|switch)[-_]|[-_](sw|switch)\d*$|core-?sw|access-?sw/i', ['switch' => 35], 'host name looks like a switch'],
        ['/^(rtr|router|gw|gateway)[-_]|[-_](rtr|router|gw)\d*$/i', ['router' => 30], 'host name looks like a router'],
        ['/^(fw|firewall)[-_]|[-_](fw|firewall)\d*$|fortigate|pfsense/i', ['firewall' => 35], 'host name looks like a firewall'],
        ['/^(srv|server|dc|esx|esxi|hyperv|proxmox|pve)[-_\d]|[-_](srv|server)\d*$/i', ['server' => 35], 'host name looks like a server'],
        ['/\bnas\b|synology|diskstation|qnap/i', ['storage' => 40], 'host name looks like a NAS'],
        ['/\bups\b/i', ['ups' => 40], 'host name looks like a UPS'],
        ['/sep[0-9a-f]{12}|yealink|polycom|\bphone\b|\bsip\b/i', ['ip-phone' => 40], 'host name looks like an IP phone'],
        ['/\btv\b|bravia|roku|firetv|chromecast|smart-?tv/i', ['media' => 40], 'host name looks like a TV/media device'],
        ['/esp[-_]?\d|tasmota|shelly|sonoff|tuya/i', ['iot' => 45], 'host name looks like an IoT device'],
    ];

    /**
     * [regex, [type value => weight], reason] matched against the LLDP/CDP platform of the neighbour.
     */
    private const array LLDP_HINTS = [
        ['/yealink|polycom|grandstream|cisco ip phone|cp-\d{4}|avaya|mitel|snom|fanvil|sip-t/i', ['ip-phone' => 60], 'LLDP says it is an IP phone'],
        ['/air-ap|aironet|unifi|uap|ruckus|aruba ap|\bap\d{3}|meraki mr|cambium|c9\d{3}ax|access point/i', ['wireless-ap' => 60], 'LLDP says it is an access point'],
        ['/catalyst|ws-c|c9[23]00|ex\d{4}|procurve|aruba \d{4}|x\d{3}|gs\d{3}|sg\d{3}|switch/i', ['switch' => 50], 'LLDP says it is a switch'],
        ['/fortigate|pa-\d|asa\d|sophos|sonicwall/i', ['firewall' => 55], 'LLDP says it is a firewall'],
        ['/routeros|mikrotik|isr\d|asr\d|edgerouter/i', ['router' => 50], 'LLDP says it is a router'],
        ['/windows|microsoft/i', ['computer-windows' => 30], 'LLDP says it runs Windows'],
        ['/linux|ubuntu|debian/i', ['computer-linux' => 25, 'server' => 10], 'LLDP says it runs Linux'],
    ];

    public function classify(Evidence $evidence): Classification
    {
        // a monitored device already has a detected OS: trust it
        if ($evidence->monitoredType !== null || $evidence->monitoredOs !== null) {
            $type = DeviceType::fromMonitoredDevice($evidence->monitoredType, $evidence->monitoredOs);
            if ($type !== DeviceType::Unknown) {
                return new Classification($type, 95, ['monitored by Ahuva NMS as ' . ($evidence->monitoredOs ?: $evidence->monitoredType)], $this->brand($evidence));
            }
        }

        $scores = [];
        $reasons = [];
        $add = function (array $weights, string $reason) use (&$scores, &$reasons): void {
            foreach ($weights as $type => $weight) {
                $scores[$type] = ($scores[$type] ?? 0) + $weight;
            }
            $reasons[] = $reason;
        };

        $hex = $evidence->macHex();
        if ($hex !== null && isset(VendorHints::VM_PREFIXES[substr($hex, 0, 6)])) {
            return new Classification(DeviceType::VirtualMachine, 90, ['MAC address belongs to ' . VendorHints::VM_PREFIXES[substr($hex, 0, 6)] . ' virtual machines'], VendorHints::VM_PREFIXES[substr($hex, 0, 6)]);
        }

        $brand = null;
        $vendor = strtolower(trim((string) $evidence->vendor));
        if ($vendor !== '') {
            foreach (VendorHints::rules() as [$regex, $name, $weights]) {
                if (preg_match($regex, $vendor)) {
                    $brand = $name;
                    $add($weights, "MAC vendor is $evidence->vendor");
                    break;
                }
            }
            $brand ??= $this->shortVendor((string) $evidence->vendor);
        } elseif ($evidence->isRandomizedMac()) {
            $add(['mobile' => 25, 'computer-windows' => 5, 'computer-mac' => 5], 'randomised private MAC (used by phones and laptops)');
        }

        foreach (array_unique($evidence->openPorts) as $port) {
            if (isset(self::PORT_HINTS[$port])) {
                [$weights, $reason] = self::PORT_HINTS[$port];
                $add($weights, $reason);
            }
        }

        // phones and tablets do not offer SSH, file sharing or screen sharing; Macs do
        if ($brand === 'Apple' && array_intersect([22, 445, 548, 5900], $evidence->openPorts) !== [] && ! in_array(62078, $evidence->openPorts, true)) {
            $add(['computer-mac' => 45], 'Apple device offering SSH, file or screen sharing (a Mac)');
        }

        if ($evidence->ttl !== null && $evidence->ttl > 0) {
            if ($evidence->ttl > 128) {
                $add(['switch' => 8, 'router' => 8, 'printer' => 6, 'camera' => 4, 'wireless-ap' => 4], "TTL $evidence->ttl (network/embedded device)");
            } elseif ($evidence->ttl > 64) {
                $add(['computer-windows' => 25, 'server' => 5], "TTL $evidence->ttl (Windows)");
            } else {
                $add(['computer-linux' => 5, 'computer-mac' => 5, 'mobile' => 5, 'iot' => 3, 'camera' => 3], "TTL $evidence->ttl (Linux/Unix based)");
            }
        }

        $web = trim(($evidence->httpTitle ?? '') . ' ' . ($evidence->httpServer ?? ''));
        if ($web !== '') {
            $this->matchFirst(self::HTTP_HINTS, $web, $add);
        }

        if ($evidence->snmpSysDescr) {
            $this->matchFirst(self::SNMP_HINTS, $evidence->snmpSysDescr, $add);
        }

        foreach (array_filter([$evidence->hostname, $evidence->netbiosName]) as $name) {
            $this->matchFirst(self::HOSTNAME_HINTS, $name, $add);
        }

        if ($evidence->netbiosName) {
            $add(['computer-windows' => 20], 'answers NetBIOS name queries');
        }

        if ($evidence->lldpPlatform) {
            $this->matchFirst(self::LLDP_HINTS, $evidence->lldpPlatform, $add);
        }

        if ($scores === []) {
            return new Classification(DeviceType::Unknown, 0, $reasons ?: ['no identifying information yet'], $brand);
        }

        arsort($scores);
        $top = array_key_first($scores);
        $topScore = $scores[$top];

        if ($topScore < self::MIN_SCORE) {
            return new Classification(DeviceType::Unknown, (int) round($topScore * 2), $reasons, $brand);
        }

        $second = array_values($scores)[1] ?? 0;
        $confidence = (int) min(99, round(40 + ($topScore - $second) * 0.9 + min($topScore, 100) * 0.25));
        // weak clues only (such as a private Wi-Fi address or a vendor that makes many kinds of devices) are a guess,
        // shown below 60 %
        if ($topScore < 40) {
            $confidence = min($confidence, 55, 30 + (int) round($topScore));
        }

        return new Classification(DeviceType::from($top), max(20, $confidence), $reasons, $brand);
    }

    /**
     * Add the weights of the first matching hint only, so one clue is not counted twice.
     */
    private function matchFirst(array $hints, string $subject, callable $add): void
    {
        foreach ($hints as [$regex, $weights, $reason]) {
            if (preg_match($regex, $subject)) {
                $add($weights, $reason);

                return;
            }
        }
    }

    private function brand(Evidence $evidence): ?string
    {
        $vendor = strtolower(trim((string) $evidence->vendor));
        if ($vendor === '') {
            return null;
        }

        foreach (VendorHints::rules() as [$regex, $name]) {
            if (preg_match($regex, $vendor)) {
                return $name;
            }
        }

        return $this->shortVendor((string) $evidence->vendor);
    }

    /**
     * "Brother Industries, Ltd." => "Brother Industries"
     */
    private function shortVendor(string $vendor): ?string
    {
        $short = trim((string) preg_replace('/[,.]?\s*(co\.?,?\s*)?(ltd|limited|inc|corp|corporation|gmbh|llc|s\.?a\.?|ag|bv|oy|ab|plc|pte|pvt|private)\b.*$/i', '', $vendor));

        return $short !== '' ? mb_substr($short, 0, 40) : null;
    }
}
