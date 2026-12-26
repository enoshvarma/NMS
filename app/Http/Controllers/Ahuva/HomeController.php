<?php

/**
 * HomeController.php
 *
 * The Ahuva NMS home page: each theme lays out the same widgets and data its own way.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @link       https://github.com/enoshvarma/NMS
 *
 * @copyright  2026 Ahuva NMS
 */

namespace App\Http\Controllers\Ahuva;

use App\Http\Controllers\Controller;
use App\Models\Dashboard;
use App\Models\UserPref;
use App\Services\Ahuva\Appearance\Appearance;
use App\Services\Ahuva\Home\HomeData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class HomeController extends Controller
{
    public static function layouts(): array
    {
        return Cache::driver('array')->rememberForever('ahuva.home.layouts', fn () => json_decode((string) file_get_contents(resource_path('definitions/home-layouts.json')), true));
    }

    /** a layout as {columns, items} */
    public static function layout(string $theme): array
    {
        $layout = self::layouts()[$theme] ?? self::layouts()['t01'];

        return isset($layout['items']) ? $layout : ['columns' => 12, 'items' => $layout];
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Dashboard::class);
        $user = $request->user();
        $theme = Appearance::settings($user)['theme'];
        $hidden = UserPref::getPref($user, 'ahuva_home_hidden'); // the model decodes JSON

        return view('ahuva.home', [
            'theme' => $theme,
            'layout' => self::layout($theme),
            'hidden' => is_array($hidden) ? array_values(array_filter((array) ($hidden[$theme] ?? []), 'is_string')) : [],
            'poll' => HomeData::pollInterval(),
            'timezone' => config('app.timezone'),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Dashboard::class);
        $validated = $request->validate([
            'sets' => 'required|string|max:400',
            'range' => 'nullable|in:' . implode(',', array_keys(HomeData::RANGES)),
        ]);

        $user = $request->user();
        $range = HomeData::RANGES[$validated['range'] ?? '24h'];
        $sets = array_values(array_unique(explode(',', $validated['sets'])));
        $unknown = array_diff($sets, HomeData::SETS);
        abort_if($unknown !== [], 422, 'Unknown data set: ' . implode(', ', array_map(fn ($s) => substr((string) preg_replace('/[^a-z0-9_]/', '', $s), 0, 20), $unknown)));
        $data = new HomeData($user, $range);

        $out = [];
        foreach ($sets as $set) {
            // a short cache keeps many open home pages from repeating the same queries
            $out[$set] = Cache::remember("ahuva.home.$user->user_id.$range.$set", 20, fn () => $data->get([$set])[$set]);
        }

        $updated = Cache::remember("ahuva.home.$user->user_id.updated", 20, fn () => \App\Models\Device::query()->hasAccess($user)->where('disabled', 0)->max('last_polled'));

        return response()->json([
            'sets' => $out,
            'updated' => $updated ? strtotime((string) $updated) : null,
            'now' => time(),
            'poll' => HomeData::pollInterval(),
        ]);
    }

    public function hidden(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Dashboard::class);
        $validated = $request->validate([
            'theme' => 'required|string|max:8',
            'hidden' => 'present|array|max:64',
            'hidden.*' => 'string|max:32|regex:/^[a-z0-9-]+$/',
        ]);
        abort_unless(Appearance::isTheme($validated['theme']), 422);

        $user = $request->user();
        $all = UserPref::getPref($user, 'ahuva_home_hidden'); // the model decodes JSON
        $all = is_array($all) ? $all : [];
        $all[$validated['theme']] = array_values(array_unique($validated['hidden']));
        UserPref::setPref($user, 'ahuva_home_hidden', $all);

        return response()->json(['ok' => true]);
    }
}
