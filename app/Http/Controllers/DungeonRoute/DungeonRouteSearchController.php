<?php

namespace App\Http\Controllers\DungeonRoute;

use App\Features\DungeonRouteCompare;
use App\Http\Controllers\Controller;
use App\Http\Requests\DungeonRoute\DungeonRouteCompareFormRequest;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Service\Cookies\GuestContext;
use App\Service\Dungeon\DungeonServiceInterface;
use App\Service\Floor\FloorResolutionServiceInterface;
use App\Service\MapContext\MapContextServiceInterface;
use App\Service\View\RequestViewContextInterface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;
use Illuminate\View\View;
use Laravel\Pennant\Feature;

class DungeonRouteSearchController extends Controller
{
    /** Stands in for the public keys of the ticked routes in the compare url the search page fills in */
    private const string COMPARE_URL_ROUTE_KEYS = '_routekeys_';

    /**
     * @param  Request          $request
     * @return RedirectResponse
     */
    public function search(
        Request $request,
    ): RedirectResponse {
        return redirect()->route('dungeon.dungeonroute.search.gameversion', [
            'gameVersion' => app(RequestViewContextInterface::class)->getCurrentUserGameVersion(),
        ]);
    }

    /**
     * @param  Request $request
     * @return View
     */
    public function select(
        Request     $request,
        GameVersion $gameVersion,
    ): View {
        return view('dungeon.dungeonroute.search.list', [
            'gameVersion' => $gameVersion,
        ]);
    }

    /**
     * @return RedirectResponse
     */
    public function searchByGameVersion(
        Request                 $request,
        GameVersion             $gameVersion,
        DungeonServiceInterface $dungeonService,
    ): RedirectResponse {
        $contextDungeon = $dungeonService->getDungeonContextForGameVersion($gameVersion, Auth::user(), app(GuestContext::class));
        if ($contextDungeon === null) {
            return redirect()->route('dungeon.dungeonroute.search.gameversion.select', [
                'gameVersion' => $gameVersion,
            ]);
        }

        return redirect()->route('dungeon.dungeonroute.search.gameversion.dungeon', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $contextDungeon,
        ]);
    }

    public function searchByDungeon(
        FormRequest                     $request,
        GameVersion                     $gameVersion,
        Dungeon                         $dungeon,
        MapContextServiceInterface      $mapContextService,
        DungeonServiceInterface         $dungeonService,
        FloorResolutionServiceInterface $floorResolutionService,
    ): View|RedirectResponse {
        $mappingVersion = $dungeon->getCurrentMappingVersionForGameVersion($gameVersion);

        if ($mappingVersion === null) {
            return redirect()->route('dungeon.dungeonroute.search.gameversion', [
                'gameVersion' => $gameVersion,
            ]);
        }

        $floor = $floorResolutionService->resolveDefaultFloor($dungeon, $mappingVersion, app(RequestViewContextInterface::class)->getMapFacadeStyle());

        $dungeonService->setDungeonContext($dungeon, Auth::user(), app(GuestContext::class));

        return view('dungeon.dungeonroute.search.gameversion.dungeon', [
            'gameVersion'         => $gameVersion,
            'dungeon'             => $dungeon,
            'floor'               => $floor,
            'parameters'          => $request->validated(),
            'title'               => __($dungeon->name),
            'mapContext'          => $mapContextService->createMapContextDungeonRouteSearch($dungeon, $mappingVersion, app(RequestViewContextInterface::class)->getMapFacadeStyle(), GameServerRegion::getUserOrDefaultRegion($request->user())),
            'keyLevelMin'         => $season?->key_level_min ?? config('keystoneguru.keystone.levels.default_min'), // @phpstan-ignore nullsafe.neverNull
            'keyLevelMax'         => $season?->key_level_max ?? config('keystoneguru.keystone.levels.default_max'), // @phpstan-ignore nullsafe.neverNull
            'gameVersionDungeons' => $dungeonService->getDungeonsForGameVersion($gameVersion, GameServerRegion::getUserOrDefaultRegion($request->user())),
            // Only routes on the mapping version the search lists may be shown together
            'routeCompare' => Feature::active(DungeonRouteCompare::class) ? [
                'maxRoutes'        => (int)config('keystoneguru.dungeon_route_compare.max_routes'),
                'mappingVersionId' => $mappingVersion->id,
                'compareUrl'       => route('dungeonroute.compare', [
                    'dungeon'   => $dungeon,
                    'routeKeys' => self::COMPARE_URL_ROUTE_KEYS,
                ]),
                'compareUrlRouteKeys'  => self::COMPARE_URL_ROUTE_KEYS,
                'hiddenQueryParameter' => DungeonRouteCompareFormRequest::HIDDEN_QUERY_PARAMETER,
            ] : null,
        ]);
    }
}
