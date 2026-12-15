<?php

namespace App\Http\Middleware;

use App\Models\GameVersion\GameVersion;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps visitors out of the Compendium of a game version that has no compendium data, and makes every compendium
 * URL generated while serving the page default to the page's game version.
 */
class EnsureGameVersionHasCompendium
{
    public function handle(Request $request, Closure $next): Response
    {
        $gameVersion = $request->route('gameVersion');
        // Implicit binding only resolves the parameter for actions that type-hint it
        if (is_string($gameVersion)) {
            $gameVersion = GameVersion::query()->where('key', $gameVersion)->first();
        }

        if ($gameVersion instanceof GameVersion && $gameVersion->has_compendium) {
            URL::defaults(['gameVersion' => $gameVersion->key]);

            return $next($request);
        }

        if ($request->ajax() || $request->expectsJson()) {
            abort(404);
        }

        Session::flash('warning', __('controller.compendium.flash.unavailable_for_game_version'));

        return redirect()->route('home');
    }
}
