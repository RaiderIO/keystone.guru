<?php

namespace App\Http\Controllers\DungeonRoute;

use App\Http\Controllers\Controller;
use App\Http\Requests\DungeonRoute\DungeonRouteDiscoverExpansionSeasonFormRequest;
use App\Models\Expansion;
use App\Service\DungeonRoute\DiscoverServiceInterface;
use App\Service\DungeonRoute\Enums\DiscoverCategory;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use Exception;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DungeonRouteDiscoverExpansionSeasonController extends Controller
{
    /**
     * @return Application|Factory|\Illuminate\Contracts\View\View|RedirectResponse
     *
     * @throws Exception
     */
    public function discoverSeason(
        DungeonRouteDiscoverExpansionSeasonFormRequest $request,
        Expansion                                      $expansion,
        DiscoverServiceInterface                       $discoverService,
        ThumbnailServiceInterface                      $thumbnailService,
    ) {
        $gameVersion = $request->getGameVersion();
        $season      = $request->getSeason();

        $discoverService = $discoverService
            ->withExpansion($expansion)
            ->withSeason($season);

        $newDungeonRoutes     = $discoverService->new();
        $popularDungeonRoutes = $discoverService->popularGroupedByDungeon();
        $thumbnailService->dungeonRoutesDisplayed($newDungeonRoutes->merge($popularDungeonRoutes->flatten(1)));

        return view('dungeonroute.discover.discover', [
            'breadcrumbs'       => 'dungeonroutes.expansion.season',
            'breadcrumbsParams' => [
                $expansion,
                $season,
            ],
            'gridDungeons'  => $season->dungeons()->active()->get(),
            'gameVersion'   => $gameVersion,
            'expansion'     => $expansion,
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
        DungeonRouteDiscoverExpansionSeasonFormRequest $request,
        Expansion                                      $expansion,
        DiscoverServiceInterface                       $discoverService,
        ThumbnailServiceInterface                      $thumbnailService,
    ) {
        $gameVersion = $request->getGameVersion();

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
        DungeonRouteDiscoverExpansionSeasonFormRequest $request,
        Expansion                                      $expansion,
        DiscoverServiceInterface                       $discoverService,
        ThumbnailServiceInterface                      $thumbnailService,
    ) {
        $gameVersion = $request->getGameVersion();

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
}
