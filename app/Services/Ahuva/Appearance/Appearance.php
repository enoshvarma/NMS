<?php

namespace App\Services\Ahuva\Appearance;

use App\Facades\LibrenmsConfig;
use App\Models\User;
use App\Models\UserPref;
use Illuminate\Support\Facades\Cache;

/**
 * Theme settings of the web interface: 14 themes (resources/definitions/themes.json and
 * html/css/themes.css), light / dark / system mode, midnight for t01 and t02, density,
 * high contrast, colour-blind safe status colours, the t08 accent and wall mode.
 *
 * Light, dark and system are stored in the existing site_style preference so the rest of
 * the interface (graphs, the light/dark switch in the user menu) keeps working.
 */
class Appearance
{
    public const MODES = ['light', 'dark', 'system', 'midnight'];
    public const MIDNIGHT_THEMES = ['t01', 't02'];
    public const DENSITIES = ['comfortable', 'compact'];
    public const ACCENTS = ['jade', 'mariner', 'neutrino', 'dark-matter'];
    public const HOMES = ['theme', 'dashboard'];

    /** user preference name => setting */
    private const PREFS = [
        'ahuva_theme' => 'theme',
        'ahuva_density' => 'density',
        'ahuva_contrast' => 'contrast',
        'ahuva_cvd' => 'cvd',
        'ahuva_accent' => 'accent',
        'ahuva_wall' => 'wall',
        'ahuva_midnight' => 'midnight',
        'ahuva_home' => 'home',
    ];

    /**
     * @return array<string, array{name: string, original: string, nav: string, number: string, table: string, icons: string}>
     */
    public static function themes(): array
    {
        return Cache::driver('array')->rememberForever('ahuva.themes', function () {
            return json_decode((string) file_get_contents(resource_path('definitions/themes.json')), true);
        });
    }

    public static function isTheme(mixed $theme): bool
    {
        return is_string($theme) && array_key_exists($theme, self::themes());
    }

    public static function locked(): bool
    {
        return (bool) LibrenmsConfig::get('ahuva.appearance.locked', false);
    }

    /**
     * @return array{theme: string, density: string, home: string}
     */
    public static function defaults(): array
    {
        $theme = LibrenmsConfig::get('ahuva.appearance.theme', 't01');
        $density = LibrenmsConfig::get('ahuva.appearance.density', 'comfortable');

        $home = LibrenmsConfig::get('ahuva.appearance.home', 'theme');

        return [
            'theme' => self::isTheme($theme) ? $theme : 't01',
            'density' => in_array($density, self::DENSITIES, true) ? $density : 'comfortable',
            'home' => in_array($home, self::HOMES, true) ? $home : 'theme',
        ];
    }

    /**
     * The settings that apply to this user (or to a visitor who is not signed in).
     *
     * @return array{theme: string, mode: string, density: string, contrast: string, cvd: string, accent: string, wall: string, home: string, locked: bool}
     */
    public static function settings(?User $user): array
    {
        $defaults = self::defaults();
        $stored = $user ? self::storedPrefs($user) : [];
        $locked = self::locked();

        $theme = ! $locked && self::isTheme($stored['theme'] ?? null) ? $stored['theme'] : $defaults['theme'];
        $density = ! $locked && in_array($stored['density'] ?? null, self::DENSITIES, true) ? $stored['density'] : $defaults['density'];
        $accent = in_array($stored['accent'] ?? null, self::ACCENTS, true) ? $stored['accent'] : 'jade';

        return [
            'theme' => $theme,
            'mode' => self::mode($user, ! empty($stored['midnight']) && in_array($theme, self::MIDNIGHT_THEMES, true)),
            'density' => $density,
            'contrast' => ! empty($stored['contrast']) ? 'high' : 'normal',
            'cvd' => ! empty($stored['cvd']) ? 'on' : 'off',
            'accent' => $accent,
            'wall' => ! empty($stored['wall']) ? 'on' : 'off',
            'home' => in_array($stored['home'] ?? null, self::HOMES, true) ? $stored['home'] : $defaults['home'],
            'locked' => $locked,
        ];
    }

    /**
     * Attributes for the <html> element. "system" is resolved in the browser before the CSS loads.
     *
     * @return array<string, string>
     */
    public static function htmlAttributes(?User $user): array
    {
        $settings = self::settings($user);

        $attributes = [
            'data-theme' => $settings['theme'],
            'data-mode' => $settings['mode'],
            'data-density' => $settings['density'],
            'data-contrast' => $settings['contrast'],
            'data-cvd' => $settings['cvd'],
            'data-wall' => $settings['wall'],
        ];

        foreach (['nav', 'number', 'table', 'icons'] as $key) {
            $attributes["data-$key"] = self::themes()[$settings['theme']][$key];
        }

        if ($settings['mode'] === 'system') {
            $attributes['data-mode-pref'] = 'system';
        }

        if ($settings['theme'] === 't08' && $settings['accent'] !== 'jade') {
            $attributes['data-accent'] = $settings['accent'];
        }

        return $attributes;
    }

    /**
     * The same attributes for a page shown on the wall view (?wall=1): dark (midnight stays
     * midnight), larger text, and data-wall-view so widget menus and page tools hide.
     *
     * @param  array<string, string>  $attributes
     * @return array<string, string>
     */
    public static function wallAttributes(array $attributes): array
    {
        unset($attributes['data-mode-pref']);
        if (($attributes['data-mode'] ?? '') !== 'midnight') {
            $attributes['data-mode'] = 'dark';
        }
        $attributes['data-wall'] = 'on';
        $attributes['data-wall-view'] = 'on';

        return $attributes;
    }

    /**
     * Save the user's choices. Light, dark and system go to site_style.
     *
     * @param  array<string, mixed>  $values  validated values
     */
    public static function save(User $user, array $values): void
    {
        if (isset($values['mode'])) {
            $style = match ($values['mode']) {
                'light' => 'light',
                'system' => 'device',
                default => 'dark', // dark and midnight
            };
            UserPref::setPref($user, 'site_style', $style);
            session()->put('preferences.site_style', $style);
            if ($style !== 'device') {
                session()->put('applied_site_style', $style);
            }
            UserPref::setPref($user, 'ahuva_midnight', $values['mode'] === 'midnight' ? 1 : 0);
        }

        foreach (['theme', 'density', 'accent', 'home'] as $key) {
            if (isset($values[$key])) {
                UserPref::setPref($user, "ahuva_$key", $values[$key]);
            }
        }

        foreach (['contrast', 'cvd', 'wall'] as $key) {
            if (array_key_exists($key, $values)) {
                UserPref::setPref($user, "ahuva_$key", $values[$key] ? 1 : 0);
            }
        }
    }

    /**
     * Forget the user's choices so the defaults apply again (light / dark follows the site default).
     */
    public static function reset(User $user): void
    {
        foreach (array_keys(self::PREFS) as $pref) {
            UserPref::forgetPref($user, $pref);
        }
        UserPref::forgetPref($user, 'site_style');
        session()->forget(['preferences.site_style', 'applied_site_style']);
    }

    /**
     * @return array<string, mixed>
     */
    private static function storedPrefs(User $user): array
    {
        return Cache::driver('array')->remember('ahuva.appearance.' . $user->user_id, 60, function () use ($user) {
            $values = UserPref::query()
                ->where('user_id', $user->user_id)
                ->whereIn('pref', array_keys(self::PREFS))
                ->get()
                ->mapWithKeys(fn (UserPref $pref) => [self::PREFS[$pref->pref] => $pref->value]);

            return $values->all();
        });
    }

    /**
     * light, dark, system or midnight, from the site_style preference (or the site default).
     */
    private static function mode(?User $user, bool $midnight): string
    {
        $style = $user ? (session('preferences.site_style') ?? UserPref::getPref($user, 'site_style')) : null;
        $style ??= LibrenmsConfig::get('site_style', 'dark');

        // the older blue and mono styles are light styles (the interface treats every style but dark as light)
        $mode = match ($style) {
            'dark' => 'dark',
            'device' => 'system',
            default => 'light',
        };

        return $mode === 'dark' && $midnight ? 'midnight' : $mode;
    }

    public static function forgetCache(User $user): void
    {
        Cache::driver('array')->forget('ahuva.appearance.' . $user->user_id);
    }
}
