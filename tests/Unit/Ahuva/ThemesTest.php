<?php

/**
 * ThemesTest.php
 *
 * The 14 themes: config file, colours only in themes.css, fonts served locally.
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

namespace LibreNMS\Tests\Unit\Ahuva;

use LibreNMS\Tests\TestCase;

final class ThemesTest extends TestCase
{
    private const array VARIABLES = [
        '--bg', '--card', '--card2', '--line', '--text', '--text2', '--primary', '--on-primary', '--link',
        '--top', '--top-text', '--side', '--side-text', '--active', '--active-text',
        '--ok', '--warn', '--major', '--crit', '--down', '--info', '--unknown', '--maint', '--selected', '--map',
        '--c1', '--c2', '--c3', '--c4', '--c5', '--c6', '--c7', '--c8',
    ];

    /** @return array<string, array<string, string>> */
    private function themes(): array
    {
        return json_decode((string) file_get_contents(base_path('resources/definitions/themes.json')), true);
    }

    public function testThereAreFourteenThemes(): void
    {
        $themes = $this->themes();
        $this->assertSame(array_map(fn ($n) => sprintf('t%02d', $n), range(1, 14)), array_keys($themes));

        foreach ($themes as $id => $theme) {
            foreach (['name', 'nav', 'number', 'table', 'icons'] as $key) {
                $this->assertNotEmpty($theme[$key] ?? null, "$id has no $key");
            }
        }
    }

    public function testEveryThemeHasLightAndDarkColours(): void
    {
        $css = (string) file_get_contents(base_path('html/css/themes.css'));

        foreach (array_keys($this->themes()) as $id) {
            $this->assertMatchesRegularExpression('/\[data-theme="' . $id . '"\]\{([^}]*)\}/', $css);
            $this->assertMatchesRegularExpression('/\[data-theme="' . $id . '"\]\[data-mode="dark"\]\{/', $css);
            preg_match('/\[data-theme="' . $id . '"\]\{([^}]*)\}/', $css, $light);
            preg_match('/\[data-theme="' . $id . '"\]\[data-mode="dark"\]\{([^}]*)\}/', $css, $dark);
            foreach (self::VARIABLES as $variable) {
                $this->assertStringContainsString($variable . ':', $light[1], "$id light has no $variable");
                $this->assertStringContainsString($variable . ':', $dark[1], "$id dark has no $variable");
            }
            foreach (['--font-head', '--font-body', '--font-mono', '--r-card', '--gap', '--row', '--size'] as $variable) {
                $this->assertStringContainsString($variable . ':', $light[1], "$id has no $variable");
            }
        }
        $this->assertStringContainsString('[data-theme="t01"][data-mode="midnight"]', $css);
        $this->assertStringContainsString('[data-theme][data-cvd="on"]', $css);
        $this->assertStringContainsString('[data-theme][data-contrast="high"]', $css);
    }

    public function testColoursLiveOnlyInThemesCss(): void
    {
        $files = [
            'html/css/ahuva-theme.css',
            'html/css/ahuva-dark.css',
            'html/css/ahuva-network.css',
            'html/css/ahuva-nav.css',
            'html/js/ahuva-nav.js',
            'resources/views/ahuva/partials/nav-extras.blade.php',
            'html/css/ahuva-widgets.css',
            'html/js/ahuva-widgets.js',
            'resources/views/ahuva/home.blade.php',
            'resources/views/ahuva/partials/home-item.blade.php',
            'html/js/ahuva-theme.js',
            'resources/views/ahuva/appearance.blade.php',
            'resources/views/ahuva/partials/theme-head.blade.php',
            'resources/views/ahuva/partials/state-sprite.blade.php',
            'resources/views/components/ahuva/state.blade.php',
            'resources/views/components/ahuva/icon.blade.php',
            'html/css/ahuva-icons.css',
            'html/js/ahuva-topology.js',
            'resources/views/ahuva/topology.blade.php',
            'resources/views/ahuva/wall.blade.php',
            'html/css/ahuva-wall.css',
            'html/js/ahuva-wall.js',
        ];

        foreach ($files as $file) {
            $text = (string) file_get_contents(base_path($file));
            preg_match_all('/#[0-9a-fA-F]{3,8}\b/', $text, $matches);
            $colours = array_diff(array_map('strtolower', $matches[0]), ['#ffffff', '#111111', '#fff']);
            $this->assertSame([], array_values($colours), "$file has colour codes outside themes.css");
            $this->assertDoesNotMatchRegularExpression('/\brgba?\(\s*\d/', $text, "$file has rgb() colours");
        }
    }

    public function testFontsAreServedLocally(): void
    {
        $css = (string) file_get_contents(base_path('html/fonts/ahuva/fonts.css'));
        $this->assertStringNotContainsString('http', $css);
        preg_match_all('/url\(([^)]+)\)/', $css, $urls);
        $this->assertNotEmpty($urls[1]);
        foreach ($urls[1] as $url) {
            $this->assertFileExists(base_path('html/fonts/ahuva/' . trim($url, '\'"')));
        }

        // every font a theme names is either a local font or a generic family
        $themes = (string) file_get_contents(base_path('html/css/themes.css'));
        preg_match_all('/--font-[a-z]+:"([^"]+)"/', $themes, $families);
        foreach (array_unique($families[1]) as $family) {
            $this->assertStringContainsString("font-family: '$family'", $css, "$family is not served locally");
        }
    }

    public function testStateSymbolsAreComplete(): void
    {
        $sprite = (string) file_get_contents(base_path('resources/views/ahuva/partials/state-sprite.blade.php'));
        foreach (['ok', 'warn', 'major', 'crit', 'down', 'info', 'maint', 'unknown', 'paused'] as $state) {
            $this->assertStringContainsString('id="s-' . $state . '"', $sprite);
        }
        $this->assertStringContainsString('.sign{fill:none;stroke:var(--sign,#fff);stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}', $sprite);
    }
}
