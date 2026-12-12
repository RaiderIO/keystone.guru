<?php

namespace App\Http\Controllers;

use App\Models\GameVersion\GameVersion;
use App\Service\Cookies\GuestContext;
use App\Service\GameVersion\GameVersionServiceInterface;
use Auth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Redirect;

class GameVersionController extends Controller
{
    public function update(
        Request                     $request,
        GameVersion                 $gameVersion,
        GameVersionServiceInterface $gameVersionService,
    ): RedirectResponse {
        /** @var \App\Models\User|null $user */
        $user                = Auth::user();
        $previousGameVersion = $gameVersionService->getGameVersion($user, app(GuestContext::class));
        $gameVersionService->setGameVersion($gameVersion, $user, app(GuestContext::class));

        // If the referer page's route contains "dungeonroutes" we redirect to the "dungeonroutes" route instead
        $referer = $request->headers->get('referer');
        if ($referer) {
            if (str_contains($referer, sprintf('/routes/%s', $previousGameVersion->key))) {
                return redirect()->route('dungeonroutes.current');
            } elseif (str_contains($referer, sprintf('/explore/%s', $previousGameVersion->key))) {
                return redirect()->route('dungeon.explore');
            } elseif (str_contains($referer, sprintf('/heatmap/%s', $previousGameVersion->key))) {
                return redirect()->route('dungeon.heatmap');
            } elseif (str_contains($referer, sprintf('/dungeonroute/search/%s', $previousGameVersion->key))) {
                return redirect()->route('dungeon.dungeonroute.search');
            }
        }

        return Redirect::back();
    }
}
