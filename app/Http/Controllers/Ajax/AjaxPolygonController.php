<?php

namespace App\Http\Controllers\Ajax;

use App\Events\Models\ModelChangedEvent;
use App\Events\Models\Polygon\PolygonChangedEvent;
use App\Events\Models\Polygon\PolygonDeletedEvent;
use App\Exceptions\Model\ModelNotPersistedException;
use App\Http\Requests\Polygon\APIPolygonFormRequest;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Polygon;
use App\Models\User;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Override;
use Throwable;

class AjaxPolygonController extends AjaxMappingModelBaseController
{
    /**
     * @return Polygon|Response
     *
     * @throws AuthorizationException
     * @throws Throwable
     */
    public function store(
        APIPolygonFormRequest       $request,
        CoordinatesServiceInterface $coordinatesService,
        DungeonRoute                $dungeonRoute,
        ?Polygon                    $polygon = null,
    ) {
        $validated = $request->validated();

        return $this->storeModel(
            $coordinatesService,
            null,
            array_merge($validated, [
                'dungeon_route_id' => $dungeonRoute->id,
                'polyline_id'      => $polygon?->polyline_id ?? -1, // @phpstan-ignore nullsafe.neverNull
            ]),
            Polygon::class,
            $polygon,
            null,
            $dungeonRoute,
        );
    }

    /**
     * The coordinates of a polygon, which its changed event leaves out: clients fetch them here on receiving it.
     *
     * @return array<string, mixed>
     */
    public function show(CoordinatesServiceInterface $coordinatesService, DungeonRoute $dungeonRoute, Polygon $polygon): array
    {
        return [
            'model_data' => $polygon->polyline?->getCoordinatesData(
                $coordinatesService,
                $dungeonRoute->getMappingVersionOrFail(),
                $polygon->floor,
            ),
        ];
    }

    /**
     * @return Response|ResponseFactory
     *
     * @throws Throwable
     */
    public function delete(DungeonRoute $dungeonRoute, Polygon $polygon)
    {
        $deleted = DB::transaction(function () use ($dungeonRoute, $polygon): bool {
            // Nothing has been written yet, so there is nothing to roll back
            if (!$polygon->delete()) {
                return false;
            }

            $this->dungeonRouteChanged($dungeonRoute, $polygon, null);

            $dungeonRoute->touch();

            return true;
        });

        if ($deleted) {
            // Broadcast only once the delete is committed, so no listener can read pre-commit state
            if (Auth::check()) {
                /** @var User $user */
                $user = Auth::getUser();

                try {
                    broadcast(new PolygonDeletedEvent($dungeonRoute, $user, $polygon));
                } catch (BroadcastException) {
                    // Ignore broadcast failures
                }
            }

            $result = response()->noContent();
        } else {
            throw new ModelNotPersistedException(__('controller.polygon.error.unable_to_delete_polygon'));
        }

        return $result;
    }

    #[Override]
    protected function getModelChangedEvent(
        CoordinatesServiceInterface $coordinatesService,
        Model                       $context,
        User                        $user,
        Polygon|Model               $model,
    ): ModelChangedEvent {
        return new PolygonChangedEvent($context, $user, $model);
    }
}
