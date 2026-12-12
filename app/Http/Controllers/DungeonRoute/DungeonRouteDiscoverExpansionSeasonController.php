<?php

namespace App\Http\Controllers\DungeonRoute;

use App\Http\Controllers\Controller;
use App\Models\Expansion;
use App\Models\GameVersion\GameVersion;
use App\Models\Season;
use App\Service\DungeonRoute\DiscoverServiceInterface;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DungeonRouteDiscoverExpansionSeasonController extends Controller
{
    /**
     * @return Application|Factory|\Illuminate\Contracts\View\View|RedirectResponse
     *
     * @throws AuthorizationException
     * @throws Exception
     */
    public function discoverSeason(
        Expansion                 $expansion,
        string                    $seasonIndex,
        DiscoverServiceInterface  $discoverService,
        ThumbnailServiceInterface $thumbnailService,
    ) {
        $gameVersion = GameVersion::active()->firstWhere('expansion_id', $expansion->id) ?? GameVersion::getDefaultGameVersion();

        $season = Season::where('expansion_id', $expansion->id)
            ->where('index', $seasonIndex)->firstOrFail();

        Gate::authorize('view', $gameVersion);
        Gate::authorize('view', $expansion);
        Gate::authorize('view', [Season::class, $season]);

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
     *
     * @throws AuthorizationException
     */
    public function discoverSeasonPopular(
        Expansion                 $expansion,
        string                    $seasonIndex,
        DiscoverServiceInterface  $discoverService,
        ThumbnailServiceInterface $thumbnailService,
    ) {
        $gameVersion = GameVersion::active()->firstWhere('expansion_id', $expansion->id) ?? GameVersion::getDefaultGameVersion();

        // Redirect to the default game version (retail, which DOES have seasons and is active)
        if (!$gameVersion->has_seasons) {
            return redirect()->route('dungeonroutes');
        }

        $season = Season::where('expansion_id', $expansion->id)->where('index', $seasonIndex)->firstOrFail();

        Gate::authorize('view', $gameVersion);
        Gate::authorize('view', $expansion);
        Gate::authorize('view', [Season::class, $season]);

        $dungeonRoutes = $discoverService
            ->withGameVersion($gameVersion)
            ->withLimit(config('keystoneguru.discover.limits.category'))
            ->popularBySeason($season);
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
     *
     * @throws AuthorizationException
     */
    public function discoverSeasonNew(
        Expansion                 $expansion,
        string                    $seasonIndex,
        DiscoverServiceInterface  $discoverService,
        ThumbnailServiceInterface $thumbnailService,
    ) {
        $gameVersion = GameVersion::active()->firstWhere('expansion_id', $expansion->id) ?? GameVersion::getDefaultGameVersion();

        // Redirect to the default game version (retail, which DOES have seasons and is active)
        if (!$gameVersion->has_seasons) {
            return redirect()->route('dungeonroutes');
        }

        $season = Season::where('expansion_id', $expansion->id)->where('index', $seasonIndex)->firstOrFail();

        Gate::authorize('view', $gameVersion);
        Gate::authorize('view', $expansion);
        Gate::authorize('view', [Season::class, $season]);

        $dungeonRoutes = $discoverService
            ->withGameVersion($gameVersion)
            ->withLimit(config('keystoneguru.discover.limits.category'))
            ->newBySeason($season);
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
