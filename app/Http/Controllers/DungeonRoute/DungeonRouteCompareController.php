<?php

namespace App\Http\Controllers\DungeonRoute;

use App\Http\Controllers\Controller;
use App\Http\Requests\DungeonRoute\DungeonRouteCompareFormRequest;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use App\Service\Floor\FloorResolutionServiceInterface;
use App\Service\MapContext\MapContextServiceInterface;
use App\Service\View\RequestViewContextInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Several routes of one dungeon and mapping version on one read-only map. A compare view does not count as a page
 * view of any of its routes.
 */
class DungeonRouteCompareController extends Controller
{
    /**
     * @throws AuthorizationException
     */
    public function view(
        DungeonRouteCompareFormRequest  $request,
        FloorResolutionServiceInterface $floorResolutionService,
        Dungeon                         $dungeon,
        string                          $routeKeys,
    ): RedirectResponse {
        $redirect = $this->guardDungeonRoutes($request, $floorResolutionService, $dungeon, 'dungeonroute.compare', []);
        if ($redirect !== null) {
            return $redirect;
        }

        $defaultFloor = $floorResolutionService->resolveDefaultFloor($dungeon, $this->getMappingVersion($request));

        // A redirect to this page may carry a warning, which would otherwise be gone by the time the floor renders
        $request->session()->reflash();

        return redirect()->route('dungeonroute.compare.floor', [
            'dungeon'    => $dungeon,
            'routeKeys'  => implode(DungeonRouteCompareFormRequest::ROUTE_KEY_SEPARATOR, $request->getRouteKeys()),
            'floorIndex' => $defaultFloor->index,
        ] + $request->validated());
    }

    /**
     * @throws AuthorizationException
     */
    public function viewFloor(
        DungeonRouteCompareFormRequest  $request,
        MapContextServiceInterface      $mapContextService,
        RequestViewContextInterface     $requestViewContext,
        FloorResolutionServiceInterface $floorResolutionService,
        Dungeon                         $dungeon,
        string                          $routeKeys,
        string                          $floorIndex,
    ): View|RedirectResponse {
        $redirect = $this->guardDungeonRoutes($request, $floorResolutionService, $dungeon, 'dungeonroute.compare.floor', [
            'floorIndex' => $floorIndex,
        ]);
        if ($redirect !== null) {
            return $redirect;
        }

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
     * Checks that the routes in the URL can be shown together, in this order: 404 for fewer than two routes, a
     * redirect to the URL cut to the most routes allowed, 404 for a key that names no route, 403 for a route the
     * viewer may not see, and a redirect to the first route when they are not all on the URL's dungeon and one
     * mapping version.
     *
     * @param  string                $routeName       The page asked for, which the cut URL leads back to
     * @param  array<string, mixed>  $routeParameters The page's parameters besides the dungeon and the route keys
     * @return RedirectResponse|null Null when the routes can be shown together
     *
     * @throws AuthorizationException
     */
    private function guardDungeonRoutes(
        DungeonRouteCompareFormRequest  $request,
        FloorResolutionServiceInterface $floorResolutionService,
        Dungeon                         $dungeon,
        string                          $routeName,
        array                           $routeParameters,
    ): ?RedirectResponse {
        $routeKeys = $request->getRouteKeys();
        abort_if(count($routeKeys) < 2, 404);

        $maxRoutes = (int)config('keystoneguru.dungeon_route_compare.max_routes');
        if (count($routeKeys) > $maxRoutes) {
            $keptRouteKeys   = array_slice($routeKeys, 0, $maxRoutes);
            $hiddenRouteKeys = array_values(array_intersect($request->getHiddenRouteKeys(), $keptRouteKeys));

            return redirect()->route($routeName, array_merge([
                'dungeon'   => $dungeon,
                'routeKeys' => implode(DungeonRouteCompareFormRequest::ROUTE_KEY_SEPARATOR, $keptRouteKeys),
            ], $routeParameters, $request->safe()->except([DungeonRouteCompareFormRequest::HIDDEN_QUERY_PARAMETER]), empty($hiddenRouteKeys) ? [] : [
                DungeonRouteCompareFormRequest::HIDDEN_QUERY_PARAMETER => implode(DungeonRouteCompareFormRequest::ROUTE_KEY_SEPARATOR, $hiddenRouteKeys),
            ]))->with('warning', __('controller.dungeonroutecompare.flash.too_many_routes', ['max' => $maxRoutes]));
        }

        $dungeonRoutes = $request->getDungeonRoutes();
        foreach ($dungeonRoutes as $dungeonRoute) {
            Gate::authorize('view', $dungeonRoute);
        }

        /** @var DungeonRoute $firstDungeonRoute */
        $firstDungeonRoute = $dungeonRoutes->first();

        $warning = null;
        if ($dungeonRoutes->contains(static fn(DungeonRoute $dungeonRoute) => $dungeonRoute->dungeon_id !== $dungeon->id)) {
            $warning = __('controller.dungeonroutecompare.flash.different_dungeons');
        } elseif ($dungeonRoutes->contains(static fn(DungeonRoute $dungeonRoute) => $dungeonRoute->mapping_version_id !== $firstDungeonRoute->mapping_version_id)) {
            $warning = __('controller.dungeonroutecompare.flash.different_mapping_versions');
        }

        if ($warning === null) {
            return null;
        }

        // Straight to the floor, since a further redirect would drop the warning
        $defaultFloor = $floorResolutionService->resolveDefaultFloor($firstDungeonRoute->dungeon, $firstDungeonRoute->getMappingVersionOrFail());

        return redirect()->route('dungeonroute.view.floor', [
            'dungeon'      => $firstDungeonRoute->dungeon,
            'dungeonroute' => $firstDungeonRoute,
            'title'        => $firstDungeonRoute->getTitleSlug(),
            'floorIndex'   => $defaultFloor->index,
        ])->with('warning', $warning);
    }

    private function getMappingVersion(DungeonRouteCompareFormRequest $request): MappingVersion
    {
        /** @var DungeonRoute $firstDungeonRoute */
        $firstDungeonRoute = $request->getDungeonRoutes()->first();

        return $firstDungeonRoute->getMappingVersionOrFail();
    }
}
