<?php

namespace App\Http\Controllers\Ajax;

use App\Events\Models\ModelChangedEvent;
use App\Events\Models\Path\PathChangedEvent;
use App\Events\Models\Path\PathDeletedEvent;
use App\Http\Requests\Path\APIPathFormRequest;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Path;
use App\Models\User;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Override;
use Teapot\StatusCode\Http;
use Throwable;

class AjaxPathController extends AjaxMappingModelBaseController
{
    /**
     * @return Path|Response
     *
     * @throws AuthorizationException
     * @throws Throwable
     */
    public function store(
        APIPathFormRequest          $request,
        CoordinatesServiceInterface $coordinatesService,
        DungeonRoute                $dungeonRoute,
        ?Path                       $path = null,
    ) {
        $validated = $request->validated();

        try {
            $result = $this->storeModel(
                $coordinatesService,
                null,
                array_merge($validated, [
                    'dungeon_route_id' => $dungeonRoute->id,
                    'polyline_id'      => $path?->polyline_id ?? -1, // @phpstan-ignore nullsafe.neverNull
                ]),
                Path::class,
                $path,
                static function (Path $path) use ($validated) {
                    // Set or unset the linked awakened obelisks now that we have an ID
                    $path->setLinkedAwakenedObeliskByMapIconId($validated['linked_awakened_obelisk_id'] ?? null);
                },
                $dungeonRoute,
            );
        } catch (ValidationException $validationException) {
            throw $validationException;
        } catch (Exception) {
            $result = response(__('controller.generic.error.not_found'), Http::NOT_FOUND);
        }

        return $result;
    }

    /**
     * Returns the coordinate data that was dropped from the path-changed broadcast (#3909) -
     * collaborating clients call this after receiving that event instead.
     *
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function show(CoordinatesServiceInterface $coordinatesService, DungeonRoute $dungeonRoute, Path $path): array
    {
        return [
            'model_data' => $path->polyline?->getCoordinatesData(
                $coordinatesService,
                $dungeonRoute->getMappingVersionOrFail(),
                $path->floor,
            ),
        ];
    }

    /**
     * @return ResponseFactory|Response
     *
     * @throws AuthorizationException
     */
    public function delete(Request $request, DungeonRoute $dungeonRoute, Path $path): ResponseFactory|Response
    {
        // route:cache serializes this method; a body whose only $this usage sits inside a
        // nested closure is reconstructed unbound. Delegating keeps a top-level $this read
        // here, and the closures below compile normally inside a regular method (#4329).
        return $this->deletePath($request, $dungeonRoute, $path);
    }

    /**
     * @return ResponseFactory|Response
     *
     * @throws AuthorizationException
     */
    private function deletePath(Request $request, DungeonRoute $dungeonRoute, Path $path): ResponseFactory|Response
    {
        try {
            $deleted = DB::transaction(function () use ($dungeonRoute, $path): bool {
                // Nothing has been written yet, so there is nothing to roll back
                if (!$path->delete()) {
                    return false;
                }

                $this->dungeonRouteChanged($dungeonRoute, $path, null);

                // Touch the route so that the thumbnail gets updated
                $dungeonRoute->touch();

                return true;
            });

            if ($deleted) {
                // Broadcast only once the delete is committed, so no listener can read pre-commit state
                if (Auth::check()) {
                    /** @var User $user */
                    $user = Auth::getUser();

                    try {
                        broadcast(new PathDeletedEvent($dungeonRoute, $user, $path));
                    } catch (BroadcastException) {
                        // Ignore broadcast failures
                    }
                }

                $result = response()->noContent();
            } else {
                $result = response(__('controller.path.error.unable_to_delete_path'), Http::INTERNAL_SERVER_ERROR);
            }
        } catch (\Exception) {
            $result = response(__('controller.generic.error.not_found'), Http::NOT_FOUND);
        }

        return $result;
    }

    #[Override]
    protected function getModelChangedEvent(
        CoordinatesServiceInterface $coordinatesService,
        Model                       $context,
        User                        $user,
        Path|Model                  $model,
    ): ModelChangedEvent {
        return new PathChangedEvent($context, $user, $model);
    }
}
