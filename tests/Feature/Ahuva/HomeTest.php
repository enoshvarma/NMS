<?php

/**
 * HomeTest.php
 *
 * The home page: each theme's own layout, the data the widgets read, device permissions,
 * hidden widgets, the start page choice, and refusal of bad input.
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
use App\Http\Controllers\Ahuva\HomeController;
use App\Models\Device;
use App\Models\Location;
use App\Models\User;
use App\Models\UserPref;
use App\Services\Ahuva\Appearance\Appearance;
use App\Services\Ahuva\Home\HomeData;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use LibreNMS\Tests\DBTestCase;

final class HomeTest extends DBTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Cache::driver('array')->flush();
        LibrenmsConfig::set('ahuva.appearance.theme', 't01');
        LibrenmsConfig::set('ahuva.appearance.locked', false);
        LibrenmsConfig::set('ahuva.appearance.home', 'theme');
    }

    private function device(string $name, int $status = 1, string $type = 'network'): Device
    {
        return Device::factory()->create([
            'hostname' => $name . '.home-test.example',
            'sysName' => $name,
            'status' => $status,
            'disabled' => 0,
            'ignore' => 0,
            'type' => $type,
        ]);
    }

    public function testHomeNeedsALogin(): void
    {
        $this->get('/ahuva/home')->assertRedirect();
        $this->getJson('/ahuva/home/data?sets=summary')->assertUnauthorized();
        $this->postJson('/ahuva/home/hidden', ['theme' => 't01', 'hidden' => []])->assertUnauthorized();
    }

    public function testEachThemeShowsItsOwnHomeLayout(): void
    {
        $user = User::factory()->admin()->create(['enabled' => true]);
        $first = ['t01' => 'W03', 't04' => 'W13', 't07' => 'W22', 't14' => 'W37'];

        foreach (array_keys(HomeController::layouts()) as $theme) {
            UserPref::setPref($user, 'ahuva_theme', $theme);
            Appearance::forgetCache($user);
            $layout = HomeController::layout($theme);
            $response = $this->actingAs($user->fresh())->get('/ahuva/home')->assertOk();
            $response->assertSee('data-theme-layout="' . $theme . '"', false);
            $response->assertSee('--cols: ' . $layout['columns'], false);
            $response->assertSee('js/ahuva-widgets.js', false);
            $response->assertSee('css/ahuva-widgets.css', false);
            if (isset($first[$theme])) {
                $response->assertSee('data-w="' . $first[$theme] . '"', false);
            }
        }

        // t01 starts with six health gauges, two columns each
        UserPref::setPref($user, 'ahuva_theme', 't01');
        Appearance::forgetCache($user);
        $html = $this->actingAs($user->fresh())->get('/ahuva/home')->getContent();
        $this->assertSame(6, substr_count($html, 'data-w="W03"'));
        // t08 has five equal columns
        UserPref::setPref($user, 'ahuva_theme', 't08');
        Appearance::forgetCache($user);
        $this->actingAs($user->fresh())->get('/ahuva/home')->assertSee('--cols: 5', false);
    }

    public function testEveryWidgetHasItsMenuStatesAndStaleMark(): void
    {
        $user = User::factory()->admin()->create(['enabled' => true]);
        $html = $this->actingAs($user)->get('/ahuva/home')->assertOk()->getContent();
        $widgets = substr_count($html, 'class="aw');
        $this->assertGreaterThan(5, $widgets);
        $this->assertSame(substr_count($html, '<section class="aw'), substr_count($html, 'class="aw-stale"'));
        $this->assertSame(substr_count($html, '<section class="aw'), substr_count($html, 'aw-loading'));

        // the script carries the menu words and every state
        $text = __('ahuva.home');
        foreach (['refresh', 'fullscreen', 'table', 'copy', 'csv', 'png', 'hide'] as $key) {
            $this->assertArrayHasKey($key, $text['menu']);
        }
        foreach (['loading', 'empty', 'error', 'retry', 'stale', 'no_source'] as $key) {
            $this->assertArrayHasKey($key, $text['state']);
        }
    }

    public function testDataEndpointReturnsTheAskedSets(): void
    {
        $user = User::factory()->admin()->create(['enabled' => true]);
        $up = $this->device('home-up-1');
        $this->device('home-up-2');
        $down = $this->device('home-down', 0);

        $json = $this->actingAs($user)->getJson('/ahuva/home/data?sets=summary,devices,categories&range=24h')
            ->assertOk()
            ->assertJsonStructure(['sets' => ['summary' => ['devices' => ['total', 'up', 'down'], 'ports', 'alerts'], 'devices', 'categories'], 'updated', 'now', 'poll'])
            ->json();

        $ids = array_column($json['sets']['devices'], 'id');
        $this->assertContains($up->device_id, $ids);
        $this->assertContains($down->device_id, $ids);
        $this->assertGreaterThanOrEqual(1, $json['sets']['summary']['devices']['down']);
        $this->assertGreaterThanOrEqual(3, $json['sets']['categories']['network']['total']);
        $this->assertGreaterThanOrEqual(60, $json['poll']);
    }

    public function testEverySetAnswersWithoutError(): void
    {
        $user = User::factory()->admin()->create(['enabled' => true]);
        $this->device('home-all-sets');
        $data = (new HomeData($user))->get(HomeData::SETS);

        foreach (HomeData::SETS as $set) {
            $this->assertArrayHasKey($set, $data);
            $this->assertFalse(is_array($data[$set]) && ($data[$set]['error'] ?? false) === true, "set $set failed");
        }
    }

    public function testSiteScoreCountsDevices(): void
    {
        $user = User::factory()->admin()->create(['enabled' => true]);
        $site = Location::factory()->create(['location' => 'Home score test site']);
        foreach ([1, 1, 1, 0] as $i => $status) {
            $this->device('home-score-' . $i, $status)->update(['location_id' => $site->id]);
        }

        $sites = collect((new HomeData($user))->get(['sites'])['sites'])->keyBy('name');
        $row = $sites['Home score test site'];
        $this->assertSame(4, $row['total']);
        $this->assertSame(1, $row['down']);
        // one of four devices down: 100 × (1 − 1 ÷ 4)
        $this->assertEquals(75, $row['score']);
        $this->assertEquals(75.0, $row['health']);
    }

    public function testDataOnlyShowsDevicesTheUserMaySee(): void
    {
        $mine = $this->device('home-mine');
        $this->device('home-theirs');
        $user = User::factory()->create(['enabled' => true]);
        $user->assignRole('user');
        $user->devicesOwned()->attach($mine->device_id);

        $json = $this->actingAs($user)->getJson('/ahuva/home/data?sets=summary,devices,top')->assertOk()->json();

        $this->assertSame([$mine->device_id], array_column($json['sets']['devices'], 'id'));
        $this->assertSame(1, $json['sets']['summary']['devices']['total']);
        // topology change history is only for users who can see every device
        $this->assertNull($this->actingAs($user)->getJson('/ahuva/home/data?sets=changes')->json('sets.changes'));
    }

    public function testBadInputIsRefused(): void
    {
        $user = User::factory()->admin()->create(['enabled' => true]);
        $this->actingAs($user)->getJson('/ahuva/home/data')->assertStatus(422);
        $this->actingAs($user)->getJson('/ahuva/home/data?sets=summary,passwords')->assertStatus(422);
        $this->actingAs($user)->getJson('/ahuva/home/data?sets=summary&range=99y')->assertStatus(422);
        $this->actingAs($user)->postJson('/ahuva/home/hidden', ['theme' => 't99', 'hidden' => []])->assertStatus(422);
        $this->actingAs($user)->postJson('/ahuva/home/hidden', ['theme' => 't01', 'hidden' => ['<script>']])->assertStatus(422);
        $this->actingAs($user)->postJson('/ahuva/home/hidden', ['theme' => 't01', 'hidden' => array_fill(0, 65, 'x')])->assertStatus(422);
        $this->actingAs($user)->postJson('/ahuva/appearance', ['home' => 'somewhere'])->assertStatus(422);
    }

    public function testHiddenWidgetsAreKeptPerTheme(): void
    {
        $user = User::factory()->admin()->create(['enabled' => true]);
        $this->actingAs($user)->postJson('/ahuva/home/hidden', ['theme' => 't01', 'hidden' => ['t01-0', 't01-2']])->assertOk();
        $this->actingAs($user)->postJson('/ahuva/home/hidden', ['theme' => 't02', 'hidden' => ['t02-1']])->assertOk();

        $this->assertSame(['t01' => ['t01-0', 't01-2'], 't02' => ['t02-1']], UserPref::getPref($user->fresh(), 'ahuva_home_hidden'));
        $this->actingAs($user->fresh())->get('/ahuva/home')->assertViewHas('hidden', ['t01-0', 't01-2']);

        $this->actingAs($user)->postJson('/ahuva/home/hidden', ['theme' => 't01', 'hidden' => []])->assertOk();
        $this->assertSame([], UserPref::getPref($user->fresh(), 'ahuva_home_hidden')['t01']);
    }

    public function testStartPageCanBeTheThemeHomeOrTheDashboards(): void
    {
        $user = User::factory()->admin()->create(['enabled' => true]);
        $this->device('home-start'); // with no devices at all, / opens the first-run page

        $this->actingAs($user)->get('/')->assertOk()->assertSee('id="ahuva-home"', false);
        $this->actingAs($user)->get('/overview')->assertOk()->assertDontSee('id="ahuva-home"', false);

        $this->actingAs($user)->postJson('/ahuva/appearance', ['home' => 'dashboard'])->assertOk();
        $this->actingAs($user->fresh())->get('/')->assertOk()->assertDontSee('id="ahuva-home"', false);

        // the administrator's default applies to users who have not chosen
        $other = User::factory()->create(['enabled' => true]);
        LibrenmsConfig::set('ahuva.appearance.home', 'dashboard');
        $this->actingAs($other)->get('/')->assertOk()->assertDontSee('id="ahuva-home"', false);

        // the menu always links both
        $this->actingAs($user)->get('/ahuva/home')->assertSee(route('ahuva.home'), false)->assertSee(route('overview'), false);
    }
}
