<?php

namespace App\Http\View\Composers;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Season;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use App\Service\View\RequestViewContextInterface;
use App\Service\View\ViewServiceInterface;
use Illuminate\View\View;

readonly class AffixesComposer implements ViewComposerInterface
{
    public function __construct(
        private ViewServiceInterface             $viewService,
        private RequestViewContextInterface      $requestViewContext,
        private SeasonServiceInterface           $seasonService,
        private SeasonAffixGroupServiceInterface $seasonAffixGroupService,
    ) {
    }

    public function compose(View $view): void
    {
        $gameServerRegion  = $this->requestViewContext->getUserOrDefaultRegion();
        $dungeonExpansions = $this->viewService->getDungeonExpansions();

        // The dungeon of an existing route cannot be changed, a new route may be of any dungeon
        $dungeonRoute = $view->getData()['dungeonroute'] ?? null;
        $dungeonRoute = $dungeonRoute instanceof DungeonRoute ? $dungeonRoute : null;
        // An existing route stays in its own season, also when its dungeon is part of a newer one
        $routeSeason    = $dungeonRoute?->getSeasonWithAffixGroups();
        $dungeonSeasons = $routeSeason !== null
            ? collect([$dungeonRoute->dungeon_id => $routeSeason])
            : $this->seasonService->getNewestSeasonsForDungeons(
                $dungeonRoute !== null ? collect([$dungeonRoute->dungeon_id]) : $dungeonExpansions->keys(),
            );
        $seasons = $dungeonSeasons->unique('id')->sortByDesc('start')->values();

        // The enemy presets of a dungeon of the current or next season go by the expansion of that season
        $presetExpansions = $dungeonExpansions;
        $listedSeasons    = array_filter([
            $this->viewService->getCurrentSeasonForRegion($gameServerRegion),
            $this->viewService->getNextSeasonForRegion($gameServerRegion),
        ]);
        foreach ($listedSeasons as $season) {
            $presetExpansions = $presetExpansions->replace(
                $season->dungeons->mapWithKeys(static fn(Dungeon $dungeon): array => [$dungeon->id => $season->expansion->key]),
            );
        }

        $view->with('expansionsData', $this->viewService->getExpansionsData($gameServerRegion));
        $view->with('presetExpansions', $presetExpansions);
        $view->with('dungeonSeasonIds', $dungeonSeasons->map(static fn(Season $season): int => $season->id));
        $view->with('seasons', $seasons);
        $view->with('defaultAffixGroupIds', $seasons->mapWithKeys(fn(Season $season): array => [
            $season->id => $this->seasonAffixGroupService->getDefaultAffixGroup($season, $gameServerRegion)?->id,
        ]));
    }
}
