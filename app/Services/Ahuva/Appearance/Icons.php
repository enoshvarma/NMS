<?php

namespace App\Services\Ahuva\Appearance;

use App\Services\Ahuva\Fingerprint\DeviceType;
use Illuminate\Support\Facades\Cache;

/**
 * Icons by meaning (router, firewall, alerts, ...). Each meaning has a line icon from Tabler
 * Icons (html/images/ahuva/icons.svg, MIT) and a solid icon from Font Awesome Free (CC BY 4.0).
 * Both are drawn in the page; the theme's icon style (themes.json "icons") decides with CSS which
 * one shows, so a theme change restyles every icon without reloading.
 */
class Icons
{
    /** device types and end device types to icon meanings */
    private const TYPES = [
        'network' => 'switch', 'switch' => 'switch', 'router' => 'router', 'core' => 'core-switch',
        'wireless' => 'access-point', 'access point' => 'access-point', 'access-point' => 'access-point', 'ap' => 'access-point',
        'firewall' => 'firewall', 'loadbalancer' => 'router',
        'server' => 'server', 'appliance' => 'server', 'hypervisor' => 'virtual-machine', 'virtual machine' => 'virtual-machine',
        'storage' => 'storage', 'nas' => 'storage',
        'power' => 'ups', 'ups' => 'ups', 'pdu' => 'ups', 'environment' => 'temperature', 'sensor' => 'temperature',
        'printer' => 'printer', 'workstation' => 'computer', 'computer' => 'computer', 'laptop' => 'computer',
        'camera' => 'camera', 'nvr' => 'video-recorder', 'collaboration' => 'ip-phone', 'ip phone' => 'ip-phone', 'phone' => 'ip-phone',
        'pbx' => 'ip-pbx', 'mobile' => 'mobile', 'tablet' => 'mobile', 'tv' => 'signage', 'display' => 'signage',
        'iot' => 'building', 'building' => 'building',
        'management' => 'server', 'optical' => 'fibre', 'voice' => 'ip-phone', 'audiovisual' => 'signage', 'surveillance' => 'camera',
        // end device and topology types (App\Services\Ahuva\Fingerprint\DeviceType)
        'wireless-ap' => 'access-point', 'computer-windows' => 'computer', 'computer-mac' => 'computer', 'computer-linux' => 'computer',
        'media' => 'signage', 'subnet' => 'cloud', 'unknown' => 'device',
    ];

    /** @return array<string, array{0: string, 1: string}> */
    public static function all(): array
    {
        return Cache::driver('array')->rememberForever('ahuva.icons', function (): array {
            $icons = json_decode((string) file_get_contents(resource_path('definitions/ahuva-icons.json')), true);

            return array_filter(is_array($icons) ? $icons : [], fn ($key) => ! str_starts_with((string) $key, '_'), ARRAY_FILTER_USE_KEY);
        });
    }

    /** @return array<string, string> */
    public static function types(): array
    {
        return self::TYPES;
    }

    public static function has(string $meaning): bool
    {
        return isset(self::all()[$meaning]);
    }

    /** meaning for a device type or end device type, "device" when unknown */
    public static function forType(?string $type): string
    {
        $type = strtolower(trim((string) $type));

        return self::TYPES[$type] ?? (self::has($type) ? $type : 'device');
    }

    /** meaning for a monitored device: its type, and the OS to tell routers and firewalls from switches */
    public static function forDevice(?string $type, ?string $os = null): string
    {
        if (strtolower((string) $type) === 'network') {
            return self::forType(DeviceType::fromMonitoredDevice($type, $os)->value);
        }

        return self::forType($type);
    }

    /** picture of a meaning for places that need an image file (maps, search, lists), below html/ */
    public static function image(string $meaning): string
    {
        $file = "images/ahuva/devices/$meaning.svg";

        return is_file(public_path($file)) ? $file : 'images/ahuva/devices/device.svg';
    }

    /** [tabler symbol id, font awesome class] */
    public static function pair(string $meaning): array
    {
        [$line, $solid] = self::all()[$meaning] ?? self::all()['device'];

        return ['ti-' . $line, 'fa-' . $solid];
    }
}
