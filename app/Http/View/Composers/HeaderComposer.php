<?php

namespace App\Http\View\Composers;

use App\Features\XalatathTheme;
use App\Models\AffixGroup\AffixGroup;
use App\Models\AffixGroup\AffixGroupEaseTier;
use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Service\AffixGroup\AffixGroupEaseTierServiceInterface;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Dungeon\DungeonServiceInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\View\RequestViewContextInterface;
use App\Service\View\ViewServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Laravel\Pennant\Feature;

readonly class HeaderComposer implements ViewComposerInterface
{
    public function __construct(
        private ViewServiceInterface               $viewService,
        private RequestViewContextInterface        $requestViewContext,
        private DungeonServiceInterface            $dungeonService,
        private SeasonAffixGroupServiceInterface   $seasonAffixGroupService,
        private AffixGroupEaseTierServiceInterface $affixGroupEaseTierService,
        private CacheServiceInterface              $cacheService,
        private Request                            $request,
    ) {
    }

    public function compose(View $view): void
    {
        // The header checks these on every page; one query resolves them all instead of one each.
        Feature::loadMissing([
            XalatathTheme::class,
        ]);

        $gameServerRegion = $this->requestViewContext->getUserOrDefaultRegion();

        $currentSeason = $this->viewService->getCurrentSeasonForRegion($gameServerRegion);

        // ViewService::getNextSeasonForRegion() already gates on Season::active - a season is seeded
        // weeks, sometimes months, before it starts so its mapping can be reviewed (#3761, #3868).
        $nextSeason = $this->viewService->getNextSeasonForRegion($gameServerRegion);

        $view->with('activeExpansions', $this->viewService->getActiveExpansions());
        $view->with('currentSeason', $currentSeason);
        $view->with('allGameVersions', $this->viewService->getAllGameVersions());

        $user = Auth::user();

        $userOrDefaultGameVersion = $this->requestViewContext->getCurrentUserGameVersion();
        $gameVersionDungeons      = $this->dungeonService->getDungeonsForGameVersion($userOrDefaultGameVersion, $gameServerRegion);
        $view->with('gameVersionDungeons', $gameVersionDungeons);
        // The saved dungeon context outlives a game version switch and a season rotation. A season's game version
        // still maps the dungeons it rotated out, so such a context gets an entry of its own next to the season's;
        // anything else the list does not offer is no selection at all, rather than one the selectors cannot show.
        $contextDungeon     = $this->requestViewContext->getCurrentDungeonContext();
        $isContextInList    = $gameVersionDungeons->contains('id', $contextDungeon->id);
        $isContextOffSeason = !$isContextInList && $this->dungeonService->isUsableInGameVersion($contextDungeon, $userOrDefaultGameVersion);
        $view->with('dungeonContextSelectedDungeon', $isContextInList || $isContextOffSeason ? $contextDungeon : null);
        $view->with('dungeonContextOffSeasonDungeon', $isContextOffSeason ? $contextDungeon : null);
        // A season's list leaves out every other dungeon the game version maps; a seasonless one lists them all
        $view->with('dungeonContextMoreLink', $userOrDefaultGameVersion->has_seasons
            ? $this->getMoreDungeonsLink($userOrDefaultGameVersion)
            : null);
        $view->with('dungeonContextMoreImageUrl', $userOrDefaultGameVersion->has_seasons
            ? $currentSeason?->expansion->getWallpaperUrl()
            : null);
        $view->with('dungeonContextExclusiveDungeonIds', $this->dungeonService->getExclusiveDungeonIds($userOrDefaultGameVersion, $gameVersionDungeons));
        // Only the chip grid of a seasonless game version compares its dungeons' views
        $view->with('dungeonContextViewShares', $userOrDefaultGameVersion->has_seasons
            ? collect()
            : $this->dungeonService->getViewShares($gameVersionDungeons));

        // The dungeon context bar follows the current season only (#3761) - the upcoming season is
        // advertised next to it as a card of its own, leading to a selection of just its dungeons.
        // Seasons are a retail concept: the dungeon selection hides every season for a game version
        // without them, so advertising one there would lead to a page that cannot show it.
        $upcomingSeason = $userOrDefaultGameVersion->has_seasons ? $nextSeason : null;

        $view->with('dungeonContextNextSeason', $upcomingSeason);
        $view->with('dungeonContextNextSeasonLink', $upcomingSeason === null ? null : route('dungeon.explore.gameversion.select', [
            'gameVersion' => $userOrDefaultGameVersion,
            'season'      => $upcomingSeason->id,
        ]));

        // Ease tiers for the dungeon-context strip ("what's easy this week", archon.gg data). The header
        // renders on every page, so the current affix group + tier lookup are resolved once and cached
        // here - the underlying data only changes ~weekly.
        $currentAffixGroup = $currentSeason === null ? null : $this->seasonAffixGroupService->getCurrentAffixGroupInRegion($currentSeason, $gameServerRegion);

        $view->with('dungeonContextCurrentAffixGroup', $currentAffixGroup);
        $view->with('dungeonContextEaseTiers', $this->getEaseTiers($currentAffixGroup));
    }

    /**
     * The full dungeon selection of the page type the request is on, so that picking a dungeon there keeps you on
     * that page type; pages without a selection of their own fall back to the explore one.
     */
    private function getMoreDungeonsLink(GameVersion $gameVersion): string
    {
        $routeName = $this->request->route()?->getName() ?? '';

        $selectRouteName = match (true) {
            str_starts_with($routeName, 'dungeon.heatmap.')            => 'dungeon.heatmap.gameversion.select',
            str_starts_with($routeName, 'dungeon.dungeonroute.search') => 'dungeon.dungeonroute.search.gameversion.select',
            default                                                    => 'dungeon.explore.gameversion.select',
        };

        return route($selectRouteName, ['gameVersion' => $gameVersion]);
    }

    /**
     * The ease tier letter per dungeon for the given affix group, shaped for a cheap per-dungeon lookup
     * in the dungeon-context cards: `[affixGroupId => [dungeonId => 'S']]`.
     *
     * @return Collection<int, Collection<int, string>>
     */
    private function getEaseTiers(?AffixGroup $currentAffixGroup): Collection
    {
        if ($currentAffixGroup === null) {
            return collect();
        }

        return $this->cacheService->remember(
            sprintf('header:dungeon_context_ease_tiers:%d', $currentAffixGroup->id),
            function () use ($currentAffixGroup) {
                // getTiersByAffixGroups() groups by affix_group_id despite its flat return type hint.
                /** @var Collection<int, Collection<int, AffixGroupEaseTier>> $grouped */
                $grouped = $this->affixGroupEaseTierService->getTiersByAffixGroups(collect([$currentAffixGroup]));

                /** @var Collection<int, Collection<int, string>> $tiersByDungeon */
                $tiersByDungeon = $grouped->map(fn(Collection $tiers) => $tiers->pluck('tier', 'dungeon_id'));

                return $tiersByDungeon;
            },
            config('keystoneguru.cache.displayed_affix_groups.ttl'),
        );
    }
}
