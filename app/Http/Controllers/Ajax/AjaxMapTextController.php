<?php

namespace App\Http\Controllers\Ajax;

use App\Events\Models\MapText\MapTextChangedEvent;
use App\Events\Models\MapText\MapTextDeletedEvent;
use App\Events\Models\ModelChangedEvent;
use App\Exceptions\Model\ModelNotPersistedException;
use App\Http\Requests\MapText\MapTextFormRequest;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Mapping\MappingVersion;
use App\Models\MapText;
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

class AjaxMapTextController extends AjaxMappingModelBaseController
{
    /**
     * @return MapText|Response
     *
     * @throws AuthorizationException
     * @throws Throwable
     */
    public function store(
        MapTextFormRequest          $request,
        CoordinatesServiceInterface $coordinatesService,
        DungeonRoute                $dungeonRoute,
        ?MapText                    $mapText = null,
    ) {
        return $this->storeModel(
            $coordinatesService,
            null,
            array_merge($request->validated(), ['dungeon_route_id' => $dungeonRoute->id]),
            MapText::class,
            $mapText,
            null,
            $dungeonRoute,
        );
    }

    /**
     * The changed event of a map text leaves its text out: clients fetch the whole text here on receiving the event.
     *
     * @return array<string, mixed>
     */
    public function show(CoordinatesServiceInterface $coordinatesService, DungeonRoute $dungeonRoute, MapText $mapText): array
    {
        return [
            'model'      => $mapText,
            'model_data' => $mapText->getCoordinatesData($coordinatesService),
        ];
    }

    /**
     * @return Response|ResponseFactory
     *
     * @throws Throwable
     */
    public function delete(DungeonRoute $dungeonRoute, MapText $mapText)
    {
        $deleted = DB::transaction(function () use ($dungeonRoute, $mapText): bool {
            // Nothing has been written yet, so there is nothing to roll back
            if (!$mapText->delete()) {
                return false;
            }

            $this->dungeonRouteChanged($dungeonRoute, $mapText, null);

            $dungeonRoute->touch();

            return true;
        });

        if ($deleted) {
            // Broadcast only once the delete is committed, so no listener can read pre-commit state
            if (Auth::check()) {
                /** @var User $user */
                $user = Auth::getUser();

                try {
                    broadcast(new MapTextDeletedEvent($dungeonRoute, $user, $mapText));
                } catch (BroadcastException) {
                    // Ignore broadcast failures
                }
            }

            $result = response()->noContent();
        } else {
            throw new ModelNotPersistedException(__('controller.map_text.error.unable_to_delete_map_text'));
        }

        return $result;
    }

    /**
     * @param MapText $model
     */
    #[Override]
    protected function addFacadeAttributes(
        CoordinatesServiceInterface $coordinatesService,
        MappingVersion              $mappingVersion,
        Model                       $model,
    ): void {
        $model->addFontScale($coordinatesService, $mappingVersion);
    }

    #[Override]
    protected function getModelChangedEvent(
        CoordinatesServiceInterface $coordinatesService,
        Model                       $context,
        User                        $user,
        MapText|Model               $model,
    ): ModelChangedEvent {
        return new MapTextChangedEvent($context, $user, $model);
    }
}
