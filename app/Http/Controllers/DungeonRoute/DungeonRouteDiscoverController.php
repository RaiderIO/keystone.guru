<?php

namespace App\Http\Controllers\DungeonRoute;

use App\Http\Controllers\Controller;
use App\Http\Requests\DungeonRoute\DungeonRouteDiscoverDungeonFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteDiscoverExpansionFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteDiscoverGameVersionFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteDiscoverSeasonFormRequest;
use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Team;
use App\Repositories\Database\DungeonRoute\Dtos\WeeklyRoute;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Service\Cookies\GuestContext;
use App\Service\Dungeon\DungeonServiceInterface;
use App\Service\DungeonRoute\DiscoverServiceInterface;
use App\Service\DungeonRoute\Enums\DiscoverCategory;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use App\Service\GameVersion\GameVersionServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Exception;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DungeonRouteDiscoverController extends Controller
{
    public function search(): RedirectResponse
    {
        return redirect()->route('dungeon.dungeonroute.search', [], 301);
    }

    public function discover(): RedirectResponse
    {
        return redirect()->route('dungeonroutes.gameVersion', [
            'gameVersion' => GameVersion::getDefaultGameVersion(),
        ]);
    }

    public function discoverCurrentGameVersion(
        GameVersionServiceInterface $gameVersionService,
        SeasonServiceInterface      $seasonService,
    ): RedirectResponse {
        $gameVersion = $gameVersionService->getGameVersion(Auth::user(), app(GuestContext::class));
        $season      = $gameVersion->has_seasons
            ? $seasonService->getCurrentSeason(GameServerRegion::getUserOrDefaultRegion(Auth::user()), $gameVersion->expansion)
            : null;

        if ($season === null) {
            return redirect()->route('dungeonroutes.gameVersion', [
                'gameVersion' => $gameVersion,
            ]);
        }

        // The season page of a game version only knows the seasons of that game version's own expansion
        if ($season->expansion_id !== $gameVersion->expansion_id) {
            return redirect()->route('dungeonroutes.expansion.season', [
                'expansion' => $season->expansion,
                'season'    => $season->index,
            ]);
        }

        return redirect()->route('dungeonroutes.season', [
            'gameVersion' => $gameVersion,
            'season'      => $season->index,
        ]);
    }

    /**
     * @return Application|Factory|\Illuminate\Contracts\View\View|RedirectResponse
     *
     * @throws Exception
     */
    public function discoverSeason(
        DungeonRouteDiscoverSeasonFormRequest $request,
        GameVersion                           $gameVersion,
        string                                $seasonIndex,
        DiscoverServiceInterface              $discoverService,
        ThumbnailServiceInterface             $thumbnailService,
    ) {
        // Redirect to the default game version (retail, which DOES have seasons and is active)
        if (!$gameVersion->has_seasons) {
            return redirect()->route('dungeonroutes');
        }

        $season = $request->getSeason();

        $discoverService = $discoverService
            ->withGameVersion($gameVersion)
            ->withSeason($season);

        $newDungeonRoutes     = $discoverService->new();
        $popularDungeonRoutes = $discoverService->popularGroupedByDungeon();
        $thumbnailService->dungeonRoutesDisplayed($newDungeonRoutes->merge($popularDungeonRoutes->flatten(1)));

        return view('dungeonroute.discover.discover', [
            'breadcrumbs'       => 'dungeonroutes.season',
            'breadcrumbsParams' => [
                $gameVersion,
                $season,
            ],
            'gridDungeons'  => $season->dungeons()->active()->get()->sortBy('id')->values(),
            'gameVersion'   => $gameVersion,
            'season'        => $season,
            'dungeonroutes' => [
                'new'     => $newDungeonRoutes,
                'popular' => $popularDungeonRoutes,
            ],
        ]);
    }

    /**
     * @return Factory|View|RedirectResponse
     */
    public function discoverSeasonPopular(
        DungeonRouteDiscoverSeasonFormRequest $request,
        GameVersion                           $gameVersion,
        string                                $seasonIndex,
        DiscoverServiceInterface              $discoverService,
        ThumbnailServiceInterface             $thumbnailService,
    ) {
        // Redirect to the default game version (retail, which DOES have seasons and is active)
        if (!$gameVersion->has_seasons) {
            return redirect()->route('dungeonroutes');
        }

        $season = $request->getSeason();

        $dungeonRoutes = $discoverService
            ->withGameVersion($gameVersion)
            ->withLimit(config('keystoneguru.discover.limits.category'))
            ->category(DiscoverCategory::Popular, $season);
        $thumbnailService->dungeonRoutesDisplayed($dungeonRoutes);

        return view('dungeonroute.discover.season.category', [
            'breadcrumbs'       => 'dungeonroutes.season.popular',
            'breadcrumbsParams' => [
                $gameVersion,
                $season,
            ],
            'gameVersion'   => $gameVersion,
            'category'      => 'popular',
            'title'         => sprintf(__('controller.dungeonroutediscover.season.popular'), __($season->name)),
            'season'        => $season,
            'dungeonroutes' => $dungeonRoutes,
        ]);
    }

    /**
     * @return Factory|View|RedirectResponse
     */
    public function discoverSeasonNew(
        DungeonRouteDiscoverSeasonFormRequest $request,
        GameVersion                           $gameVersion,
        string                                $seasonIndex,
        DiscoverServiceInterface              $discoverService,
        ThumbnailServiceInterface             $thumbnailService,
    ) {
        // Redirect to the default game version (retail, which DOES have seasons and is active)
        if (!$gameVersion->has_seasons) {
            return redirect()->route('dungeonroutes');
        }

        $season = $request->getSeason();

        $dungeonRoutes = $discoverService
            ->withGameVersion($gameVersion)
            ->withLimit(config('keystoneguru.discover.limits.category'))
            ->category(DiscoverCategory::New, $season);
        $thumbnailService->dungeonRoutesDisplayed($dungeonRoutes);

        return view('dungeonroute.discover.season.category', [
            'breadcrumbs'       => 'dungeonroutes.season.new',
            'breadcrumbsParams' => [
                $gameVersion,
                $season,
            ],
            'gameVersion'   => $gameVersion,
            'category'      => 'new',
            'title'         => sprintf(__('controller.dungeonroutediscover.season.new'), __($season->name)),
            'season'        => $season,
            'dungeonroutes' => $dungeonRoutes,
        ]);
    }

    /**
     * @return Application|Factory|\Illuminate\Contracts\View\View|RedirectResponse
     */
    public function discoverExpansion(
        DungeonRouteDiscoverExpansionFormRequest $request,
        Expansion                                $expansion,
        DiscoverServiceInterface                 $discoverService,
        GameVersionServiceInterface              $gameVersionService,
        ThumbnailServiceInterface                $thumbnailService,
    ) {
        $discoverService = $discoverService->withExpansion($expansion);

        $gameVersion = $gameVersionService->getGameVersion(Auth::user(), app(GuestContext::class));

        $newDungeonRoutes     = $discoverService->new();
        $popularDungeonRoutes = $discoverService->popularGroupedByDungeon();
        $thumbnailService->dungeonRoutesDisplayed($newDungeonRoutes->merge($popularDungeonRoutes->flatten(1)));

        return view('dungeonroute.discover.discover', [
            'breadcrumbs'       => 'dungeonroutes.expansion',
            'breadcrumbsParams' => [$expansion],
            'gridDungeons'      => $expansion->dungeonsAndRaids()->active()->get()->sortBy('id')->values(),
            'gameVersion'       => $gameVersion,
            'expansion'         => $expansion,
            'dungeonroutes'     => [
                'new'     => $newDungeonRoutes,
                'popular' => $popularDungeonRoutes,
            ],
        ]);
    }

    public function discoverGameVersion(
        DungeonRouteDiscoverGameVersionFormRequest $request,
        GameVersion                                $gameVersion,
        DungeonServiceInterface                    $dungeonService,
    ) : RedirectResponse {
        $contextDungeon = $dungeonService->getDungeonContextForGameVersion($gameVersion, Auth::user(), app(GuestContext::class))
            ?? $dungeonService->getDungeonContext(Auth::user(), app(GuestContext::class));

        return redirect()->route('dungeonroutes.discoverdungeon', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $contextDungeon,
        ]);
    }

    /**
     * @throws Exception
     */
    public function discoverDungeon(
        DungeonRouteDiscoverDungeonFormRequest $request,
        GameVersion                            $gameVersion,
        Dungeon                                $dungeon,
        DiscoverServiceInterface               $discoverService,
        SeasonServiceInterface                 $seasonService,
        DungeonServiceInterface                $dungeonService,
        DungeonRouteRepositoryInterface        $dungeonRouteRepository,
        ThumbnailServiceInterface              $thumbnailService,
    ): View {
        $discoverService = $discoverService
            ->withGameVersion($gameVersion)
            ->excludeTeam(Team::getRaiderIOTeam());

        $userOrDefaultRegion = GameServerRegion::getUserOrDefaultRegion(Auth::user());
        $currentSeason       = $seasonService->getCurrentSeason($userOrDefaultRegion);

        // The popular ordering is season-scoped when the dungeon belongs to the current season.
        if ($currentSeason?->hasDungeon($dungeon)) {
            $discoverService = $discoverService->withSeason($currentSeason);
        }

        // Weekly routes keep their WeeklyRoute DTOs so the overview can read the archetype (WeeklyRoute->type)
        $dungeonWeeklyRoutes = $dungeonRouteRepository->getWeeklyRoutes($userOrDefaultRegion, $dungeon)[$dungeon->key] ?? collect();
        $weeklyRoutes        = $dungeonWeeklyRoutes
            ->filter(fn(WeeklyRoute $weeklyRoute) => $weeklyRoute->dungeonRoute !== null)
            ->values();

        $dungeonService->setDungeonContext($dungeon, Auth::user(), app(GuestContext::class));

        // The overview is the paginated popular leaderboard: the standalone popular/new category pages
        // fold into this page (they redirect here).
        $paginator = $discoverService->popularByDungeonPaginated(
            $dungeon,
            (int)config('keystoneguru.discover.limits.leaderboard'),
        );
        // The weekly hero band only renders on the first page
        $thumbnailService->dungeonRoutesDisplayed(
            ($paginator->onFirstPage() ? $weeklyRoutes->map(fn(WeeklyRoute $weeklyRoute) => $weeklyRoute->dungeonRoute) : collect())
                ->merge($paginator->items()),
        );

        return view('dungeonroute.discover.dungeon.overview', [
            'breadcrumbs'         => 'dungeonroutes.discoverdungeon',
            'gameVersion'         => $gameVersion,
            'dungeon'             => $dungeon,
            'weeklyRoutes'        => $weeklyRoutes,
            'paginator'           => $paginator,
            'gameVersionDungeons' => $dungeonService->getDungeonsForGameVersion($gameVersion, $userOrDefaultRegion),
        ]);
    }

    public function discoverPopular(
        DungeonRouteDiscoverGameVersionFormRequest $request,
        GameVersion                                $gameVersion,
        DiscoverServiceInterface                   $discoverService,
        ThumbnailServiceInterface                  $thumbnailService,
    ): View {
        $dungeonRoutes = $discoverService
            ->withGameVersion($gameVersion)
            ->withLimit(config('keystoneguru.discover.limits.category'))
            ->category(DiscoverCategory::Popular);
        $thumbnailService->dungeonRoutesDisplayed($dungeonRoutes);

        return view('dungeonroute.discover.category', [
            'breadcrumbs'   => 'dungeonroutes.popular',
            'gameVersion'   => $gameVersion,
            'category'      => 'popular',
            'title'         => __('controller.dungeonroutediscover.popular'),
            'dungeonroutes' => $dungeonRoutes,
        ]);
    }

    public function discoverNew(
        DungeonRouteDiscoverGameVersionFormRequest $request,
        GameVersion                                $gameVersion,
        DiscoverServiceInterface                   $discoverService,
        ThumbnailServiceInterface                  $thumbnailService,
    ): View {
        $dungeonRoutes = $discoverService
            ->withGameVersion($gameVersion)
            ->withLimit(config('keystoneguru.discover.limits.category'))
            ->category(DiscoverCategory::New);
        $thumbnailService->dungeonRoutesDisplayed($dungeonRoutes);

        return view('dungeonroute.discover.category', [
            'breadcrumbs'   => 'dungeonroutes.new',
            'gameVersion'   => $gameVersion,
            'category'      => 'new',
            'title'         => __('controller.dungeonroutediscover.new'),
            'dungeonroutes' => $dungeonRoutes,
        ]);
    }

    /**
     * The popular category is folded into the base dungeon page; the URL stays crawlable.
     */
    public function discoverDungeonPopular(
        DungeonRouteDiscoverDungeonFormRequest $request,
        GameVersion                            $gameVersion,
        Dungeon                                $dungeon,
    ): RedirectResponse {
        return $this->redirectToDiscoverDungeon($gameVersion, $dungeon);
    }

    /**
     * The new category is folded into the base dungeon page; the URL stays crawlable.
     */
    public function discoverDungeonNew(
        DungeonRouteDiscoverDungeonFormRequest $request,
        GameVersion                            $gameVersion,
        Dungeon                                $dungeon,
    ): RedirectResponse {
        return $this->redirectToDiscoverDungeon($gameVersion, $dungeon);
    }

    private function redirectToDiscoverDungeon(GameVersion $gameVersion, Dungeon $dungeon): RedirectResponse
    {
        return redirect()->route('dungeonroutes.discoverdungeon', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
        ], 301);
    }
}
