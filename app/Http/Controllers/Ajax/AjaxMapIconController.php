<?php

namespace App\Http\Controllers\Ajax;

use App\Events\Models\MapIcon\MapIconChangedEvent;
use App\Events\Models\MapIcon\MapIconDeletedEvent;
use App\Events\Models\ModelChangedEvent;
use App\Http\Requests\MapIcon\MapIconDeleteFormRequest;
use App\Http\Requests\MapIcon\MapIconFormRequest;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\MapIcon;
use App\Models\Mapping\MappingModelInterface;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Exception;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Override;
use Teapot\StatusCode\Http;
use Throwable;

class AjaxMapIconController extends AjaxMappingModelBaseController
{
    #[Override]
    protected function shouldCallMappingChanged(
        ?MappingModelInterface $beforeModel,
        ?MappingModelInterface $afterModel,
    ): bool {
        /** @var MapIcon|null $beforeModel */
        /** @var MapIcon|null $afterModel */
        return $beforeModel?->dungeon_route_id === null || $afterModel?->dungeon_route_id === null;
    }

    /**
     * @return array<string, mixed>|ResponseFactory|Response
     *
     * @throws Exception
     */
    public function delete(MapIconDeleteFormRequest $request, ?DungeonRoute $dungeonRoute, MapIcon $mapIcon): array|ResponseFactory|Response
    {
        // route:cache serializes this method; a body whose only $this usage sits inside a
        // nested closure is reconstructed unbound. Delegating keeps a top-level $this read
        // here, and the closures below compile normally inside a regular method (#4329).
        return $this->deleteMapIcon($request, $dungeonRoute, $mapIcon);
    }

    /**
     * @return array<string, mixed>|ResponseFactory|Response
     *
     * @throws Exception
     */
    private function deleteMapIcon(MapIconDeleteFormRequest $request, ?DungeonRoute $dungeonRoute, MapIcon $mapIcon): array|ResponseFactory|Response
    {
        $dungeonRoute = $mapIcon->dungeonRoute;

        try {
            $deleted = DB::transaction(function () use ($dungeonRoute, $mapIcon): bool {
                // Nothing has been written yet, so there is nothing to roll back
                if (!$mapIcon->delete()) {
                    return false;
                }

                // Only when icons that are sticky to the map are saved
                if ($dungeonRoute === null) {
                    // Trigger mapping changed event so the mapping gets saved across all environments
                    $this->mappingChanged($mapIcon, null);
                } else {
                    $this->dungeonRouteChanged($dungeonRoute, $mapIcon, null);

                    $dungeonRoute->touch();
                }

                return true;
            });

            if ($deleted) {
                // Broadcast only once the delete is committed, so no listener can read pre-commit state
                $user = Auth::user();
                if ($user !== null) {
                    try {
                        broadcast(new MapIconDeletedEvent($dungeonRoute ?? $mapIcon->floor->dungeon, $user, $mapIcon));
                    } catch (BroadcastException) {
                        // Ignore broadcast failures
                    }
                }

                $result = response()->noContent();
            } else {
                $result = ['result' => 'error'];
            }
        } catch (Exception) {
            $result = response(__('controller.generic.error.not_found'), Http::NOT_FOUND);
        }

        return $result;
    }

    /**
     * @throws Throwable
     */
    public function dungeonRouteStore(
        CoordinatesServiceInterface $coordinatesService,
        MapIconFormRequest          $request,
        DungeonRoute                $dungeonRoute,
        ?MapIcon                    $mapIcon = null,
    ): MapIcon {
        return $this->storeMapIcon($coordinatesService, $request, null, $mapIcon);
    }

    /**
     * @throws Throwable
     */
    public function adminStore(
        CoordinatesServiceInterface $coordinatesService,
        MapIconFormRequest          $request,
        MappingVersion              $mappingVersion,
        ?MapIcon                    $mapIcon = null,
    ): MapIcon {
        return $this->storeMapIcon($coordinatesService, $request, $mappingVersion, $mapIcon);
    }

    /**
     * @return array<string, mixed>|ResponseFactory|Response
     *
     * @throws Exception
     */
    public function adminDelete(MapIconDeleteFormRequest $request, MappingVersion $mappingVersion, MapIcon $mapIcon): array|ResponseFactory|Response
    {
        return $this->delete($request, null, $mapIcon);
    }

    protected function getModelChangedEvent(
        CoordinatesServiceInterface $coordinatesService,
        Model                       $context,
        User                        $user,
        MapIcon|Model               $model,
    ): ModelChangedEvent {
        /** @var \App\Models\User $authUser */
        $authUser = Auth::getUser();

        return new MapIconChangedEvent($coordinatesService, $context, $authUser, $model);
    }

    /**
     * @param MappingVersion|null $mappingVersion Set for the admin endpoint, which edits the mapping itself
     *
     * @throws Throwable
     */
    private function storeMapIcon(
        CoordinatesServiceInterface $coordinatesService,
        MapIconFormRequest          $request,
        ?MappingVersion             $mappingVersion,
        ?MapIcon                    $mapIcon,
    ): MapIcon {
        $dungeonRoute                  = $request->getDungeonRoute();
        $validated                     = $request->validated();
        $validated['dungeon_route_id'] = $dungeonRoute?->id;
        // The team is only assigned once the icon is saved, and only when the user may share icons with it
        $validated['team_id'] = null;
        $assignableTeam       = $request->getAssignableTeam();

        /** @var MapIcon */
        return $this->storeModel(
            $coordinatesService,
            $mappingVersion,
            $validated,
            MapIcon::class,
            $mapIcon,
            static function (MapIcon $mapIcon) use ($validated, $assignableTeam) {
                if ($assignableTeam !== null) {
                    $mapIcon->update([
                        'team_id'          => $assignableTeam->id,
                        'dungeon_route_id' => null,
                    ]);
                }

                // Set or unset the linked awakened obelisks now that we have an ID
                $mapIcon->setLinkedAwakenedObeliskByMapIconId($validated['linked_awakened_obelisk_id'] ?? null);
            },
            // Can be null, it will then default to the dungeon internally
            $dungeonRoute,
        );
    }
}
