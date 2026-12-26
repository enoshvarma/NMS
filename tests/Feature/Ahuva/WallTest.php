<?php

/**
 * WallTest.php
 *
 * The wall view: full screen without menus, the screens a user can choose, saving the
 * choice, and pages shown on the wall (?wall=1) in dark mode without menus.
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

namespace LibreNMS\Tests\Feature\Ahuva;

use App\Facades\LibrenmsConfig;
use App\Models\Dashboard;
use App\Models\User;
use App\Models\UserPref;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use LibreNMS\Tests\DBTestCase;

final class WallTest extends DBTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::driver('array')->flush();
        LibrenmsConfig::set('ahuva.appearance.theme', 't01');
        LibrenmsConfig::set('ahuva.appearance.locked', false);
    }

    private function user(): User
    {
        return User::factory()->admin()->create(['enabled' => true]);
    }

    /**
     * The settings the wall page hands to its script.
     *
     * @return array<string, mixed>
     */
    private function config(string $html): array
    {
        $this->assertSame(1, preg_match("/window\\.ahuvaWall = JSON\\.parse\\('(.*)'\\);/", $html, $m));

        return json_decode((string) json_decode('"' . $m[1] . '"'), true);
    }

    public function testWallNeedsALogin(): void
    {
        $this->get('/ahuva/wall')->assertRedirect();
        $this->postJson('/ahuva/wall', ['screens' => ['home'], 'seconds' => 30])->assertUnauthorized();
    }

    public function testWallIsDarkWithoutMenusAndHasTheDefaultScreens(): void
    {
        $user = $this->user();
        UserPref::setPref($user, 'site_style', 'light');

        $html = $this->actingAs($user)->get('/ahuva/wall')->assertOk()->getContent();

        $this->assertStringContainsString('data-wall-view="on"', $html);
        $this->assertStringContainsString('data-mode="dark"', $html);
        $this->assertStringNotContainsString('<nav class="navbar', $html);
        $this->assertStringNotContainsString('ahuva-bottombar', $html);
        $this->assertStringNotContainsString('ahuva-footer', $html);
        $this->assertStringContainsString('id="aww-clock"', $html);
        $this->assertStringContainsString('ahuva-wall.js', $html);
        $config = $this->config($html);
        $this->assertSame(['home', 'topology', 'alerts'], $config['screens']);
        $this->assertSame(30, $config['seconds']);
        // every screen is on this server and opens in wall mode
        foreach ($config['available'] as $screen) {
            $this->assertStringStartsWith(url('/'), $screen['url']);
            $this->assertStringEndsWith('wall=1&bare=yes', $screen['url']);
        }
    }

    public function testDashboardsAreScreensToo(): void
    {
        $user = $this->user();
        $dashboard = Dashboard::create(['user_id' => $user->user_id, 'dashboard_name' => 'Core links', 'access' => 0]);

        $this->actingAs($user)->get('/ahuva/wall')->assertOk()
            ->assertSee('Dashboard: Core links')
            ->assertSee('dashboard-' . $dashboard->dashboard_id);
    }

    public function testChoiceIsSavedAndChecked(): void
    {
        $user = $this->user();

        $this->actingAs($user)->postJson('/ahuva/wall', ['screens' => ['health', 'home'], 'seconds' => 45])->assertOk();
        $this->assertSame(['screens' => ['health', 'home'], 'seconds' => 45], UserPref::getPref($user, 'ahuva_wall'));
        $config = $this->config($this->actingAs($user)->get('/ahuva/wall')->getContent());
        $this->assertSame(['health', 'home'], $config['screens']);
        $this->assertSame(45, $config['seconds']);

        // unknown screens, a dashboard the user cannot see, too fast, too slow, none at all
        foreach ([
            ['screens' => ['home', 'evil'], 'seconds' => 30],
            ['screens' => ['dashboard-999999'], 'seconds' => 30],
            ['screens' => ['home'], 'seconds' => 5],
            ['screens' => ['home'], 'seconds' => 6000],
            ['screens' => [], 'seconds' => 30],
            ['screens' => ['home', 'home'], 'seconds' => 30],
        ] as $bad) {
            $this->actingAs($user)->postJson('/ahuva/wall', $bad)->assertUnprocessable();
        }
        $this->assertSame(['screens' => ['health', 'home'], 'seconds' => 45], UserPref::getPref($user, 'ahuva_wall'));
    }

    public function testDeletedDashboardIsDroppedFromTheChoice(): void
    {
        $user = $this->user();
        UserPref::setPref($user, 'ahuva_wall', ['screens' => ['dashboard-999999'], 'seconds' => 3]);

        $config = $this->config($this->actingAs($user)->get('/ahuva/wall')->assertOk()->getContent());
        $this->assertSame(['home', 'topology', 'alerts'], $config['screens']);
        $this->assertSame(15, $config['seconds']);
    }

    public function testPagesShownOnTheWallAreDarkAndBare(): void
    {
        $user = $this->user();
        UserPref::setPref($user, 'site_style', 'light');

        $normal = $this->actingAs($user)->get('/ahuva/home')->assertOk()->getContent();
        $this->assertStringContainsString('data-mode="light"', $normal);
        $this->assertStringNotContainsString('data-wall-view', $normal);
        $this->assertStringContainsString('/ahuva/wall', $normal);

        $wall = $this->actingAs($user)->get('/ahuva/home?wall=1&bare=yes')->assertOk()->getContent();
        $this->assertStringContainsString('data-wall-view="on"', $wall);
        $this->assertStringContainsString('data-wall="on"', $wall);
        $this->assertStringContainsString('data-mode="dark"', $wall);
        $this->assertStringNotContainsString('<nav class="navbar', $wall);
        $this->assertStringNotContainsString('ahuva-footer', $wall);
    }
}
