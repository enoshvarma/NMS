<?php

/**
 * AppearanceTest.php
 *
 * The Appearance page: 14 themes, saving per user, validation, the administrator's
 * default and lock, and the theme attributes on every page.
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
use App\Models\User;
use App\Models\UserPref;
use App\Services\Ahuva\Appearance\Appearance;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use LibreNMS\Tests\DBTestCase;

final class AppearanceTest extends DBTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::driver('array')->flush();
        LibrenmsConfig::set('ahuva.appearance.theme', 't01');
        LibrenmsConfig::set('ahuva.appearance.density', 'comfortable');
        LibrenmsConfig::set('ahuva.appearance.locked', false);
    }

    private function user(): User
    {
        return User::factory()->create(['enabled' => true]);
    }

    public function testPageNeedsALogin(): void
    {
        $this->get('/ahuva/appearance')->assertRedirect();
        $this->postJson('/ahuva/appearance', ['theme' => 't02'])->assertUnauthorized();
    }

    public function testPageShowsAllFourteenThemes(): void
    {
        $response = $this->actingAs($this->user())->get('/ahuva/appearance')->assertOk();

        foreach (Appearance::themes() as $id => $theme) {
            $response->assertSee('data-theme-card="' . $id . '"', false);
            $response->assertSee($theme['name']);
        }
        $this->assertCount(14, Appearance::themes());
        // a normal user does not see the administrator's default
        $response->assertDontSee('id="ap-admin"', false);
    }

    public function testEveryPageCarriesTheThemeAttributes(): void
    {
        $user = $this->user();
        $response = $this->actingAs($user)->get('/ahuva/appearance')->assertOk();

        $response->assertSee('data-theme="t01"', false)
            ->assertSee('data-density="comfortable"', false)
            ->assertSee('data-contrast="normal"', false)
            ->assertSee('data-cvd="off"', false)
            ->assertSee('data-wall="off"', false)
            ->assertSee('css/themes.css', false)
            ->assertSee('fonts/ahuva/fonts.css', false)
            ->assertSee('css/ahuva-theme.css', false)
            ->assertSee('id="s-ok"', false)
            ->assertSee('id="s-paused"', false);
    }

    public function testUserSavesTheirChoices(): void
    {
        $user = $this->user();

        $this->actingAs($user)->postJson('/ahuva/appearance', [
            'theme' => 't08',
            'mode' => 'light',
            'density' => 'compact',
            'accent' => 'mariner',
            'contrast' => true,
            'cvd' => true,
            'wall' => false,
        ])->assertOk()->assertJsonPath('settings.theme', 't08');

        $this->assertSame('t08', UserPref::getPref($user, 'ahuva_theme'));
        $this->assertSame('light', UserPref::getPref($user, 'site_style'));

        Cache::driver('array')->flush();
        $settings = Appearance::settings($user);
        $this->assertSame('t08', $settings['theme']);
        $this->assertSame('light', $settings['mode']);
        $this->assertSame('compact', $settings['density']);
        $this->assertSame('mariner', $settings['accent']);
        $this->assertSame('high', $settings['contrast']);
        $this->assertSame('on', $settings['cvd']);
        $this->assertSame('off', $settings['wall']);

        $attributes = Appearance::htmlAttributes($user);
        $this->assertSame('mariner', $attributes['data-accent']);
        $this->assertSame('t08', $attributes['data-theme']);
    }

    public function testSystemAndMidnightModes(): void
    {
        $user = $this->user();

        $this->actingAs($user)->postJson('/ahuva/appearance', ['theme' => 't02', 'mode' => 'system'])->assertOk();
        $this->assertSame('device', UserPref::getPref($user, 'site_style'));
        Cache::driver('array')->flush();
        $this->assertSame('system', Appearance::settings($user)['mode']);

        $this->actingAs($user)->postJson('/ahuva/appearance', ['mode' => 'midnight'])->assertOk();
        Cache::driver('array')->flush();
        $this->assertSame('dark', UserPref::getPref($user, 'site_style'));
        $this->assertSame('midnight', Appearance::settings($user)['mode']);

        // midnight only exists for t01 and t02
        $this->actingAs($user)->postJson('/ahuva/appearance', ['theme' => 't05'])->assertOk();
        Cache::driver('array')->flush();
        $this->assertSame('dark', Appearance::settings($user)['mode']);
    }

    public function testBadValuesAreRefused(): void
    {
        $user = $this->user();

        foreach ([
            ['theme' => 't15'],
            ['theme' => '<script>'],
            ['mode' => 'neon'],
            ['density' => 'tiny'],
            ['accent' => 'red'],
            ['contrast' => 'maybe'],
        ] as $values) {
            $this->actingAs($user)->postJson('/ahuva/appearance', $values)->assertUnprocessable();
        }
        $this->assertNull(UserPref::getPref($user, 'ahuva_theme'));
    }

    public function testResetGoesBackToTheDefault(): void
    {
        $user = $this->user();
        $this->actingAs($user)->postJson('/ahuva/appearance', ['theme' => 't11', 'wall' => true, 'mode' => 'light'])->assertOk();

        $this->actingAs($user)->postJson('/ahuva/appearance/reset')->assertOk()->assertJsonPath('settings.theme', 't01');

        $this->assertNull(UserPref::getPref($user, 'ahuva_theme'));
        $this->assertNull(UserPref::getPref($user, 'ahuva_wall'));
        $this->assertNull(UserPref::getPref($user, 'site_style'));
    }

    public function testOnlyAdministratorsSetTheDefault(): void
    {
        $this->actingAs($this->user())
            ->postJson('/ahuva/appearance/default', ['theme' => 't03', 'density' => 'compact', 'locked' => true])
            ->assertForbidden();
        $this->assertSame('t01', LibrenmsConfig::get('ahuva.appearance.theme'));
    }

    public function testAdministratorSetsAndLocksTheDefault(): void
    {
        $admin = User::factory()->admin()->create(['enabled' => true]);
        $user = $this->user();
        $this->actingAs($user)->postJson('/ahuva/appearance', ['theme' => 't09', 'density' => 'comfortable'])->assertOk();

        $this->actingAs($admin)->get('/ahuva/appearance')->assertOk()->assertSee('id="ap-admin"', false);
        $this->actingAs($admin)
            ->postJson('/ahuva/appearance/default', ['theme' => 't14', 'density' => 'compact', 'locked' => true])
            ->assertOk();

        $this->assertSame('t14', LibrenmsConfig::get('ahuva.appearance.theme'));
        $this->assertTrue(LibrenmsConfig::get('ahuva.appearance.locked'));

        // locked: everybody gets the default theme and density, whatever they chose
        Cache::driver('array')->flush();
        $settings = Appearance::settings($user);
        $this->assertSame('t14', $settings['theme']);
        $this->assertSame('compact', $settings['density']);
        $this->assertTrue($settings['locked']);

        // and a locked user cannot change them
        $this->actingAs($user)->postJson('/ahuva/appearance', ['theme' => 't02', 'contrast' => true])->assertOk();
        $this->assertSame('t09', UserPref::getPref($user, 'ahuva_theme'));
        $this->assertSame(1, (int) UserPref::getPref($user, 'ahuva_contrast'));

        $this->actingAs($user)->get('/ahuva/appearance')->assertOk()->assertSee('id="ap-locked"', false)->assertSee('data-theme="t14"', false);
    }

    public function testAppearanceIsInTheUserMenu(): void
    {
        $this->actingAs($this->user())->get('/ahuva/appearance')->assertOk()->assertSee(url('ahuva/appearance'), false);
    }

    public function testEachThemeBringsItsOwnMenuLayout(): void
    {
        $expected = ['t01' => 'top', 't02' => 'left', 't03' => 'rail', 't06' => 'left+rail', 't10' => 'top3', 't13' => 'left+tabs', 't14' => 'top+panel'];
        $user = $this->user();

        foreach ($expected as $theme => $nav) {
            $this->actingAs($user)->postJson('/ahuva/appearance', ['theme' => $theme])->assertOk();
            $this->actingAs($user)->get('/ahuva/appearance')->assertOk()
                ->assertSee('data-theme="' . $theme . '"', false)
                ->assertSee('data-nav="' . $nav . '"', false);
        }
    }

    public function testMenuLayoutPartsAreOnEveryPage(): void
    {
        $this->actingAs($this->user())->get('/ahuva/appearance')->assertOk()
            ->assertSee('css/ahuva-nav.css', false)
            ->assertSee('js/ahuva-nav.js', false)
            ->assertSee('id="ahuva-section"', false)
            ->assertSee('id="ahuva-panel-toggle"', false)
            ->assertSee('class="ahuva-toolrail"', false)
            ->assertSee('class="ahuva-bottombar"', false)
            ->assertSee(route('devices'), false);
    }

    public function testIconsFollowTheThemesIconStyle(): void
    {
        $user = $this->user();
        $this->actingAs($user)->postJson('/ahuva/appearance', ['theme' => 't10'])->assertOk();
        Cache::driver('array')->flush();

        $response = $this->actingAs($user->fresh())->get('/ahuva/appearance')->assertOk();
        $response->assertSee('data-icons="tile"', false)
            ->assertSee('data-number="plain"', false)
            ->assertSee('data-table="bars"', false)
            ->assertSee('css/ahuva-icons.css', false)
            ->assertSee('window.ahuvaIconSet', false)
            // menu icons: one component draws a line and a solid icon, CSS picks one
            ->assertSee('data-ai="devices"', false)
            ->assertSee('images/ahuva/icons.svg#ti-server', false)
            ->assertSee('fa-solid fa-server', false)
            // preview cards show each theme's own icon style
            ->assertSee('data-icons="ring"', false)
            ->assertSee('data-icons="solid-badge"', false);
    }
}
