<?php

namespace App\Http\Controllers\DungeonRoute;

use App\Http\Controllers\Controller;
use App\Http\Requests\DungeonRoute\DungeonRouteCompareEmbedFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteCompareFormRequest;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use App\Service\Floor\FloorResolutionServiceInterface;
use App\Service\MapContext\MapContextServiceInterface;
use App\Service\View\RequestViewContextInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\App;
use Illuminate\View\View;

/**
 * Several routes of one dungeon and mapping version on one read-only map. A compare view does not count as a page
 * view of any of its routes.
 */
class DungeonRouteCompareController extends Controller
{
    public function view(
        DungeonRouteCompareFormRequest  $request,
        FloorResolutionServiceInterface $floorResolutionService,
        Dungeon                         $dungeon,
        string                          $routeKeys,
    ): RedirectResponse {
        $defaultFloor = $floorResolutionService->resolveDefaultFloor($dungeon, $this->getMappingVersion($request));

        return redirect()->route('dungeonroute.compare.floor', [
            'dungeon'    => $dungeon,
            'routeKeys'  => implode(DungeonRouteCompareFormRequest::ROUTE_KEY_SEPARATOR, $request->getRouteKeys()),
            'floorIndex' => $defaultFloor->index,
        ] + $request->validated());
    }

    public function viewFloor(
        DungeonRouteCompareFormRequest  $request,
        MapContextServiceInterface      $mapContextService,
        RequestViewContextInterface     $requestViewContext,
        FloorResolutionServiceInterface $floorResolutionService,
        Dungeon                         $dungeon,
        string                          $routeKeys,
        string                          $floorIndex,
    ): View|RedirectResponse {
        $mappingVersion = $this->getMappingVersion($request);
        $resolvedFloor  = $floorResolutionService->resolveRequestedFloor($dungeon, $mappingVersion, $floorIndex);

        if (!$resolvedFloor->isCanonical) {
            return redirect()->route('dungeonroute.compare.floor', [
                'dungeon'    => $dungeon,
                'routeKeys'  => implode(DungeonRouteCompareFormRequest::ROUTE_KEY_SEPARATOR, $request->getRouteKeys()),
                'floorIndex' => $resolvedFloor->floor->index,
            ] + $request->validated());
        }

        $dungeonRoutes = $request->getDungeonRoutes();

        return view('dungeonroute.compare', [
            'dungeon'         => $dungeon,
            'mappingVersion'  => $mappingVersion,
            'floor'           => $resolvedFloor->floor,
            'dungeonRoutes'   => $dungeonRoutes,
            'hiddenRouteKeys' => $request->getHiddenRouteKeys(),
            'parameters'      => $request->safe()->except([DungeonRouteCompareFormRequest::HIDDEN_QUERY_PARAMETER]),
            'mapContext'      => $mapContextService->createMapContextDungeonRouteCompare(
                $dungeon,
                $mappingVersion,
                $dungeonRoutes,
                User::getCurrentUserMapFacadeStyle(),
                GameServerRegion::getUserOrDefaultRegion($request->user()),
                $requestViewContext->shouldFollowKillZonePathWalkGraph(),
            ),
        ]);
    }

    /**
     * The compare page for an iframe on another site. It gets no cookies there, so nothing in it may depend on the
     * session.
     */
    public function embed(
        DungeonRouteCompareEmbedFormRequest $request,
        MapContextServiceInterface          $mapContextService,
        RequestViewContextInterface         $requestViewContext,
        FloorResolutionServiceInterface     $floorResolutionService,
        Dungeon                             $dungeon,
        string                              $routeKeys,
        ?string                             $floorIndex = null,
    ): View {
        $locale = $request->validated('locale') ?? App::getLocale();
        App::setLocale(config('language.short_to_long')[$locale] ?? $locale);

        // User::getCurrentUserMapFacadeStyle() returns the forced style from here on
        User::forceMapFacadeStyle($request->getMapFacadeStyle() ?? User::getCurrentUserMapFacadeStyle());

        $mappingVersion = $this->getMappingVersion($request);
        $floor          = $floorIndex === null
            ? $floorResolutionService->resolveDefaultFloor($dungeon, $mappingVersion)
            : $floorResolutionService->resolveRequestedFloor($dungeon, $mappingVersion, $floorIndex)->floor;

        $dungeonRoutes = $request->getDungeonRoutes();
        $dungeon->load(['expansion', 'floors']);

        return view('dungeonroute.compareembed', [
            'dungeon'         => $dungeon,
            'mappingVersion'  => $mappingVersion,
            'floor'           => $floor,
            'dungeonRoutes'   => $dungeonRoutes,
            'hiddenRouteKeys' => $request->getHiddenRouteKeys(),
            'parameters'      => $request->safe()->except(DungeonRouteCompareEmbedFormRequest::COMPARE_ONLY_PARAMETERS),
            'embedOptions'    => [
                'style'                 => $request->getStyle(),
                'headerBackgroundColor' => $request->getHeaderBackgroundColor(),
                'mapBackgroundColor'    => $request->getMapBackgroundColor(),
                'show'                  => [
                    'enemyInfo'      => $request->isShowEnemyInfo(),
                    'legend'         => $request->isShowLegend(),
                    'differences'    => $request->isShowDifferences(),
                    'floorSelection' => $dungeon->floorsForMapFacade(
                        $mappingVersion,
                        User::getCurrentUserMapFacadeStyle() === MapFacadeStyle::Facade,
                        true,
                    )->active()->count() > 1,
                ],
            ],
            'mapContext' => $mapContextService->createMapContextDungeonRouteCompare(
                $dungeon,
                $mappingVersion,
                $dungeonRoutes,
                User::getCurrentUserMapFacadeStyle(),
                GameServerRegion::getUserOrDefaultRegion($request->user()),
                $requestViewContext->shouldFollowKillZonePathWalkGraph(),
            ),
        ]);
    }

    private function getMappingVersion(DungeonRouteCompareFormRequest $request): MappingVersion
    {
        /** @var DungeonRoute $firstDungeonRoute */
        $firstDungeonRoute = $request->getDungeonRoutes()->first();

        return $firstDungeonRoute->getMappingVersionOrFail();
    }
}
