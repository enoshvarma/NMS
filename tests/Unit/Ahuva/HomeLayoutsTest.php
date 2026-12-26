<?php

/**
 * HomeLayoutsTest.php
 *
 * Every theme has a home layout built from known widgets and data sets, and every widget
 * named in a layout has a renderer.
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

use App\Services\Ahuva\Home\HomeData;
use LibreNMS\Tests\TestCase;

final class HomeLayoutsTest extends TestCase
{
    private function layouts(): array
    {
        $layouts = json_decode((string) file_get_contents(base_path('resources/definitions/home-layouts.json')), true);
        $this->assertIsArray($layouts, 'home-layouts.json is not valid JSON');

        return $layouts;
    }

    /** every widget item in a layout, groups and tabs opened */
    private function items(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            if (! empty($item['group'])) {
                $out = array_merge($out, $this->items($item['items']));
            } else {
                $out[] = $item;
                $out = array_merge($out, $this->items($item['items'] ?? []));
            }
        }

        return $out;
    }

    public function testEveryThemeHasAHomeLayout(): void
    {
        $themes = array_keys(json_decode((string) file_get_contents(base_path('resources/definitions/themes.json')), true));
        $this->assertSame($themes, array_keys($this->layouts()));
    }

    public function testLayoutsUseKnownWidgetsAndSets(): void
    {
        $js = (string) file_get_contents(base_path('html/js/ahuva-widgets.js'));
        $titles = __('ahuva.home.titles');

        foreach ($this->layouts() as $theme => $layout) {
            $items = $this->items($layout['items'] ?? $layout);
            $this->assertNotEmpty($items, $theme);
            foreach ($items as $item) {
                $this->assertMatchesRegularExpression('/^(W\d\d|sitescore|objcard|views|schedule|devtable|split)$/', $item['w'], $theme);
                $this->assertStringContainsString('R.' . $item['w'] . ' = function', $js, "$theme uses {$item['w']}, which has no renderer");
                $this->assertArrayHasKey($item['title'], $titles, "$theme: title {$item['title']} has no text");
                foreach (array_filter(explode(',', (string) ($item['set'] ?? ''))) as $set) {
                    $this->assertContains($set, HomeData::SETS, "$theme: unknown data set $set");
                }
                $span = $item['span'] ?? 12;
                $this->assertTrue($span >= 1 && $span <= 12, "$theme: span $span");
            }
        }
    }

    public function testRowsFitTheGrid(): void
    {
        foreach ($this->layouts() as $theme => $layout) {
            $columns = $layout['columns'] ?? 12;
            foreach ($layout['items'] ?? $layout as $item) {
                $this->assertLessThanOrEqual($columns, $item['span'] ?? 12, $theme);
                if (! empty($item['group']) && isset($item['columns'])) {
                    foreach ($item['items'] as $child) {
                        $this->assertLessThanOrEqual($item['columns'], $child['span'] ?? 12, $theme);
                    }
                }
            }
        }
    }

    public function testWidgetsNeverWriteDataAsHtml(): void
    {
        $js = (string) file_get_contents(base_path('html/js/ahuva-widgets.js'));
        $this->assertStringNotContainsString('innerHTML', $js);
        $this->assertStringNotContainsString('insertAdjacentHTML', $js);
        $this->assertStringNotContainsString('eval(', $js);
        $this->assertDoesNotMatchRegularExpression('#https?://(?!www\.w3\.org/2000/svg)#', $js, 'widgets must not load anything from the internet');
    }
}
