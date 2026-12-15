<?php

namespace App\Http\Controllers\Compendium;

use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Service\Dungeon\DungeonServiceInterface;
use App\Service\View\RequestViewContextInterface;
use Illuminate\Support\Facades\Auth;

trait ResolvesCompendiumContextDungeon
{
    /**
     * The visitor's context dungeon when the game version shows it, otherwise the game version's first dungeon.
     */
    private function getContextDungeonForGameVersion(GameVersion $gameVersion, DungeonServiceInterface $dungeonService): Dungeon
    {
        $contextDungeon = app(RequestViewContextInterface::class)->getCurrentDungeonContext();
        if ($contextDungeon->isShownInGameVersion($gameVersion)) {
            return $contextDungeon;
        }

        return $dungeonService->getDungeonsForGameVersion($gameVersion, GameServerRegion::getUserOrDefaultRegion(Auth::user()))->first()
            ?? $contextDungeon;
    }
}
