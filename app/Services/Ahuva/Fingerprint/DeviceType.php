<?php

/**
 * DeviceType.php
 *
 * The kinds of device Ahuva NMS can recognise on a network, with the label and
 * icon used for each one in the topology map and the device lists.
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

enum DeviceType: string
{
    case Router = 'router';
    case Switch = 'switch';
    case Firewall = 'firewall';
    case WirelessAp = 'wireless-ap';
    case Server = 'server';
    case Windows = 'computer-windows';
    case Mac = 'computer-mac';
    case Linux = 'computer-linux';
    case Mobile = 'mobile';
    case Printer = 'printer';
    case Camera = 'camera';
    case Nvr = 'nvr';
    case IpPhone = 'ip-phone';
    case Ups = 'ups';
    case Storage = 'storage';
    case Media = 'media';
    case Iot = 'iot';
    case VirtualMachine = 'virtual-machine';
    case AccessControl = 'access-control';
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::Router => 'Router',
            self::Switch => 'Switch',
            self::Firewall => 'Firewall',
            self::WirelessAp => 'Wireless access point',
            self::Server => 'Server',
            self::Windows => 'Windows computer',
            self::Mac => 'Mac computer',
            self::Linux => 'Linux computer',
            self::Mobile => 'Phone / tablet',
            self::Printer => 'Printer',
            self::Camera => 'IP camera',
            self::Nvr => 'NVR / DVR recorder',
            self::IpPhone => 'IP phone',
            self::Ups => 'UPS / power',
            self::Storage => 'Storage / NAS',
            self::Media => 'TV / media device',
            self::Iot => 'IoT / smart device',
            self::VirtualMachine => 'Virtual machine',
            self::AccessControl => 'Access control / biometric',
            self::Unknown => 'Unknown device',
        };
    }

    /**
     * Font Awesome 6 (solid) class for HTML.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Router => 'fa-solid fa-route',
            self::Switch => 'fa-solid fa-network-wired',
            self::Firewall => 'fa-solid fa-shield-halved',
            self::WirelessAp => 'fa-solid fa-wifi',
            self::Server => 'fa-solid fa-server',
            self::Windows => 'fa-solid fa-desktop',
            self::Mac => 'fa-solid fa-laptop',
            self::Linux => 'fa-solid fa-terminal',
            self::Mobile => 'fa-solid fa-mobile-screen',
            self::Printer => 'fa-solid fa-print',
            self::Camera => 'fa-solid fa-video',
            self::Nvr => 'fa-solid fa-hard-drive',
            self::IpPhone => 'fa-solid fa-phone',
            self::Ups => 'fa-solid fa-car-battery',
            self::Storage => 'fa-solid fa-database',
            self::Media => 'fa-solid fa-tv',
            self::Iot => 'fa-solid fa-microchip',
            self::VirtualMachine => 'fa-solid fa-cube',
            self::AccessControl => 'fa-solid fa-fingerprint',
            self::Unknown => 'fa-solid fa-circle-question',
        };
    }

    /**
     * Font Awesome 6 (solid) glyph, used by the canvas-drawn topology map.
     */
    public function glyph(): string
    {
        return match ($this) {
            self::Router => "\u{f4d7}",
            self::Switch => "\u{f6ff}",
            self::Firewall => "\u{f3ed}",
            self::WirelessAp => "\u{f1eb}",
            self::Server => "\u{f233}",
            self::Windows => "\u{f390}",
            self::Mac => "\u{f109}",
            self::Linux => "\u{f120}",
            self::Mobile => "\u{f3cf}",
            self::Printer => "\u{f02f}",
            self::Camera => "\u{f03d}",
            self::Nvr => "\u{f0a0}",
            self::IpPhone => "\u{f095}",
            self::Ups => "\u{f5df}",
            self::Storage => "\u{f1c0}",
            self::Media => "\u{f26c}",
            self::Iot => "\u{f2db}",
            self::VirtualMachine => "\u{f1b2}",
            self::AccessControl => "\u{f577}",
            self::Unknown => "\u{f059}",
        };
    }

    /**
     * Network infrastructure worth monitoring with SNMP.
     */
    public function isInfrastructure(): bool
    {
        return in_array($this, [self::Router, self::Switch, self::Firewall, self::WirelessAp], true);
    }

    /**
     * Devices that are worth adding to monitoring when found (with SNMP, or ping only).
     */
    public function isMonitorable(): bool
    {
        return $this->isInfrastructure() || in_array($this, [self::Server, self::Printer, self::Camera, self::Nvr, self::Ups, self::Storage, self::AccessControl], true);
    }

    /**
     * Map an Ahuva NMS device record (type and os) to a device type.
     */
    public static function fromMonitoredDevice(?string $type, ?string $os = null): self
    {
        $os = strtolower((string) $os);

        if (preg_match('/fortigate|fortios|panos|pfsense|opnsense|sonicwall|sophos|asa|checkpoint|watchguard|cyberoam/', $os)) {
            return self::Firewall;
        }

        return match (strtolower((string) $type)) {
            'network' => preg_match('/routeros|vyos|edgeos|iosxr|junos|vrp|timos|mikrotik/', $os) ? self::Router : self::Switch,
            'firewall' => self::Firewall,
            'wireless' => self::WirelessAp,
            'server', 'appliance', 'loadbalancer' => self::Server,
            'workstation' => self::Windows,
            'printer' => self::Printer,
            'power' => self::Ups,
            'storage' => self::Storage,
            'camera', 'video' => self::Camera,
            'collaboration', 'voice' => self::IpPhone,
            default => self::Unknown,
        };
    }
}
