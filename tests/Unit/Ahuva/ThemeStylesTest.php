<?php

/**
 * ThemeStylesTest.php
 *
 * The choices CSS cannot express (icon style, number tiles, table style) are read by one set of
 * components: every value a theme uses is handled, every icon meaning has a local line icon and
 * a local solid icon, and nothing is loaded from the internet.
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

use App\Services\Ahuva\Appearance\Appearance;
use App\Services\Ahuva\Appearance\Icons;
use App\Services\Ahuva\Fingerprint\DeviceType;
use LibreNMS\Tests\TestCase;

final class ThemeStylesTest extends TestCase
{
    private const ICON_STYLES = ['line', 'line-duotone', 'line-glow', 'solid', 'solid-badge', 'tile', 'ring'];

    public function testEveryThemeUsesKnownStyles(): void
    {
        foreach (Appearance::themes() as $id => $theme) {
            $this->assertContains($theme['icons'], self::ICON_STYLES, "$id icons");
            $this->assertContains($theme['number'], ['plain', 'filled'], "$id number");
            $this->assertContains($theme['table'], ['lines', 'grid', 'zebra', 'tinted', 'bars'], "$id table");
        }
    }

    public function testEveryStyleHasRules(): void
    {
        $icons = (string) file_get_contents(base_path('html/css/ahuva-icons.css'));
        foreach (array_diff(self::ICON_STYLES, ['line']) as $style) {
            $this->assertStringContainsString('[data-icons="' . $style . '"]', $icons, "icon style $style has no rules");
        }

        $theme = (string) file_get_contents(base_path('html/css/ahuva-theme.css'));
        foreach (['grid', 'zebra', 'tinted', 'bars'] as $style) {
            $this->assertStringContainsString('html[data-table="' . $style . '"]', $theme, "table style $style has no rules");
        }

        $widgets = (string) file_get_contents(base_path('html/css/ahuva-widgets.css'));
        $this->assertStringContainsString('html[data-number="filled"]', $widgets);
        $this->assertStringContainsString('html[data-number="plain"]', $widgets);

        // the layouts no longer switch the number style per widget: the theme decides
        $this->assertStringNotContainsString('"plain"', (string) file_get_contents(base_path('resources/definitions/home-layouts.json')));
    }

    public function testEveryIconHasALocalLineAndSolidIcon(): void
    {
        $sprite = (string) file_get_contents(base_path('html/images/ahuva/icons.svg'));
        $fontAwesome = (string) file_get_contents(base_path('html/css/fontawesome.min.css'));
        $this->assertFileExists(base_path('html/images/ahuva/LICENSE-tabler-icons.txt'));
        $this->assertStringNotContainsString('<script', $sprite);
        $this->assertDoesNotMatchRegularExpression('/(?:xlink:)?href=|https?:/', preg_replace('/^<svg xmlns="http:\/\/www\.w3\.org\/2000\/svg">/', '', $sprite));

        $icons = Icons::all();
        $this->assertGreaterThanOrEqual(44, count($icons));
        foreach ($icons as $meaning => [$line, $solid]) {
            $this->assertStringContainsString('<symbol id="ti-' . $line . '"', $sprite, "$meaning has no line icon");
            $this->assertMatchesRegularExpression('/\.fa-' . preg_quote($solid, '/') . '[,:{]/', $fontAwesome, "$meaning has no solid icon");
        }
    }

    public function testDeviceTypesMapToIcons(): void
    {
        foreach (Icons::types() as $type => $meaning) {
            $this->assertTrue(Icons::has($meaning), "type $type maps to unknown icon $meaning");
        }
        foreach (DeviceType::cases() as $type) {
            $this->assertTrue(Icons::has(Icons::forType($type->value)), $type->value);
        }
        $this->assertSame('access-point', Icons::forType('wireless-ap'));
        $this->assertSame('firewall', Icons::forType('Firewall'));
        $this->assertSame('device', Icons::forType('something-new'));
        $this->assertSame(['ti-router', 'fa-route'], Icons::pair('router'));
        $this->assertSame(Icons::pair('device'), Icons::pair('no-such-meaning'));
    }

    public function testEveryThemeHasASafeSeriesNumber(): void
    {
        $css = (string) file_get_contents(base_path('html/css/ahuva-theme.css'));
        $this->assertStringContainsString('html[data-theme] { --series-safe: 8; }', $css);
        $this->assertStringContainsString('html[data-theme="t09"] { --series-safe: 2; }', $css);
        $this->assertStringContainsString('html[data-theme="t03"][data-mode="light"] { --series-safe: 5; }', $css);

        $js = (string) file_get_contents(base_path('html/js/ahuva-widgets.js'));
        $this->assertStringContainsString("getPropertyValue('--series-safe')", $js);
        $this->assertStringContainsString('function groupOther(plot)', $js);
    }

    public function testPhonesShowTablesAsCardsAndTheWallHidesActions(): void
    {
        $css = (string) file_get_contents(base_path('html/css/ahuva-theme.css'));
        $phone = substr($css, (int) strpos($css, '@media (max-width: 767px) {', (int) strpos($css, 'tables as cards')));
        $this->assertStringContainsString('table.ah-cards > tbody > tr {', $phone);
        $this->assertStringContainsString('content: attr(data-label);', $phone);
        $this->assertStringContainsString('html[data-wall-view]:not(:has(.ahuva-wall)) :is(button, .btn, .actionBar, input, select)', $css);

        $js = (string) file_get_contents(base_path('html/js/ahuva-theme.js'));
        $this->assertStringContainsString("window.matchMedia('(max-width: 767px)')", $js);
        $this->assertStringContainsString('function labelTables()', $js);

        // the topology groups large networks by site
        $topology = (string) file_get_contents(base_path('html/js/ahuva-topology.js'));
        $this->assertStringContainsString('const SITE_LIMIT = 250;', $topology);
    }
}
