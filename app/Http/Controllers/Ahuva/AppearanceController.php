<?php

/**
 * AppearanceController.php
 *
 * Ahuva NMS appearance settings: choose one of the 14 themes, light / dark / system
 * (and midnight for t01 and t02), density, high contrast, colour-blind safe status
 * colours, the t08 accent and wall mode. Administrators set the default and can lock it.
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

namespace App\Http\Controllers\Ahuva;

use App\Facades\LibrenmsConfig;
use App\Http\Controllers\Controller;
use App\Services\Ahuva\Appearance\Appearance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AppearanceController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('ahuva.appearance', [
            'themes' => Appearance::themes(),
            'settings' => Appearance::settings($user),
            'defaults' => Appearance::defaults(),
            'isAdmin' => $user->can('settings.update'),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $locked = Appearance::locked();
        $values = $request->validate([
            'theme' => ['sometimes', Rule::in(array_keys(Appearance::themes()))],
            'mode' => ['sometimes', Rule::in(Appearance::MODES)],
            'density' => ['sometimes', Rule::in(Appearance::DENSITIES)],
            'accent' => ['sometimes', Rule::in(Appearance::ACCENTS)],
            'contrast' => ['sometimes', 'boolean'],
            'cvd' => ['sometimes', 'boolean'],
            'wall' => ['sometimes', 'boolean'],
            'home' => ['sometimes', Rule::in(Appearance::HOMES)],
        ]);

        if ($locked) {
            // the administrator has fixed the theme and density for everyone
            unset($values['theme'], $values['density']);
        }

        $user = $request->user();
        Appearance::save($user, $values);
        Appearance::forgetCache($user);

        return response()->json(['status' => 'ok', 'settings' => Appearance::settings($user)]);
    }

    public function reset(Request $request): JsonResponse
    {
        $user = $request->user();
        Appearance::reset($user);
        Appearance::forgetCache($user);

        return response()->json(['status' => 'ok', 'settings' => Appearance::settings($user)]);
    }

    /**
     * Administrators: the default theme and density for everyone, and the lock.
     */
    public function saveDefault(Request $request): JsonResponse
    {
        $this->authorize('settings.update');

        $values = $request->validate([
            'theme' => ['required', Rule::in(array_keys(Appearance::themes()))],
            'density' => ['required', Rule::in(Appearance::DENSITIES)],
            'locked' => ['required', 'boolean'],
            'home' => ['sometimes', Rule::in(Appearance::HOMES)],
        ]);

        LibrenmsConfig::persist('ahuva.appearance.theme', $values['theme']);
        LibrenmsConfig::persist('ahuva.appearance.density', $values['density']);
        LibrenmsConfig::persist('ahuva.appearance.locked', (bool) $values['locked']);
        if (isset($values['home'])) {
            LibrenmsConfig::persist('ahuva.appearance.home', $values['home']);
        }
        Log::info('Ahuva appearance default changed', [
            'user' => $request->user()->username,
            'theme' => $values['theme'],
            'density' => $values['density'],
            'locked' => (bool) $values['locked'],
            'home' => $values['home'] ?? null,
        ]);

        return response()->json(['status' => 'ok', 'defaults' => Appearance::defaults(), 'locked' => Appearance::locked()]);
    }
}
