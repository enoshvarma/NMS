<?php

/**
 * WallController.php
 *
 * Ahuva NMS wall view: a full-screen page for a wall or control-room screen. It shows the
 * screens the user chose (home, topology, alerts, health, availability map and their
 * dashboards) one after the other, with a clock and the time of the last update. Read-only.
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

use App\Http\Controllers\Controller;
use App\Models\Dashboard;
use App\Models\User;
use App\Models\UserPref;
use App\Services\Ahuva\Home\HomeData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WallController extends Controller
{
    public const DEFAULT_SCREENS = ['home', 'topology', 'alerts'];
    public const DEFAULT_SECONDS = 30;
    public const MIN_SECONDS = 15;
    public const MAX_SECONDS = 600;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Dashboard::class);
        $user = $request->user();
        $available = $this->available($user);
        $settings = $this->settings($user, $available);

        return view('ahuva.wall', [
            'ahuva_wall' => true,
            'ahuva_bare' => true,
            'available' => $available,
            'settings' => $settings,
            'poll' => HomeData::pollInterval(),
            'timezone' => config('app.timezone'),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Dashboard::class);
        $user = $request->user();
        $keys = array_keys($this->available($user));
        $values = $request->validate([
            'screens' => 'required|array|min:1|max:20',
            'screens.*' => ['string', 'distinct', Rule::in($keys)],
            'seconds' => 'required|integer|min:' . self::MIN_SECONDS . '|max:' . self::MAX_SECONDS,
        ]);

        UserPref::setPref($user, 'ahuva_wall', [
            'screens' => array_values($values['screens']),
            'seconds' => (int) $values['seconds'],
        ]);

        return response()->json(['ok' => true]);
    }

    /**
     * Screens this user can show, keyed by a stable name. Every URL is on this server.
     *
     * @return array<string, array{name: string, url: string}>
     */
    private function available(User $user): array
    {
        $wall = ['wall' => '1', 'bare' => 'yes'];
        $screens = [
            'home' => ['name' => __('ahuva.wall.screens.home'), 'url' => route('ahuva.home', $wall)],
            'topology' => ['name' => __('ahuva.wall.screens.topology'), 'url' => route('ahuva.topology', $wall)],
            'alerts' => ['name' => __('ahuva.wall.screens.alerts'), 'url' => route('faults') . '?' . http_build_query($wall)],
            'health' => ['name' => __('ahuva.wall.screens.health'), 'url' => route('ahuva.health', $wall)],
            'availability' => ['name' => __('ahuva.wall.screens.availability'), 'url' => route('maps.availability', $wall)],
        ];

        $dashboards = Dashboard::hasAccess($user)->orderBy('dashboard_name')->limit(50)->get(['dashboard_id', 'dashboard_name']);
        foreach ($dashboards as $dashboard) {
            $screens['dashboard-' . $dashboard->dashboard_id] = [
                'name' => __('ahuva.wall.screens.dashboard', ['name' => $dashboard->dashboard_name]),
                'url' => route('dashboard.show', ['dashboard' => $dashboard->dashboard_id] + $wall),
            ];
        }

        return $screens;
    }

    /**
     * The saved choice, without screens that no longer exist (a deleted dashboard).
     *
     * @param  array<string, array{name: string, url: string}>  $available
     * @return array{screens: string[], seconds: int}
     */
    private function settings(User $user, array $available): array
    {
        $stored = UserPref::getPref($user, 'ahuva_wall'); // the model decodes JSON
        $stored = is_array($stored) ? $stored : [];
        $screens = array_values(array_filter((array) ($stored['screens'] ?? []), fn ($key) => is_string($key) && isset($available[$key])));
        $seconds = (int) ($stored['seconds'] ?? self::DEFAULT_SECONDS);

        return [
            'screens' => $screens ?: array_values(array_intersect(self::DEFAULT_SCREENS, array_keys($available))),
            'seconds' => min(self::MAX_SECONDS, max(self::MIN_SECONDS, $seconds)),
        ];
    }
}
