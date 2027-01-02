<?php

namespace App\Http\Controllers\Ajax;

use App\Exceptions\Model\ModelNotPersistedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Arrow\APIArrowFormRequest;
use App\Models\Arrow;
use App\Models\DungeonRoute\DungeonRoute;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MapObject\MapObjectServiceInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class AjaxArrowController extends Controller
{
    /**
     * @throws Throwable
     */
    public function store(
        APIArrowFormRequest       $request,
        MapObjectServiceInterface $mapObjectService,
        DungeonRoute              $dungeonRoute,
        ?Arrow                    $arrow = null,
    ): Arrow {
        return $mapObjectService->saveMapObject(Arrow::class, $arrow, $request->validated(), null, $dungeonRoute, $request->user());
    }

    /**
     * Returns the coordinate data that was dropped from the arrow-changed broadcast (#3909) -
     * collaborating clients call this after receiving that event instead.
     *
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function show(CoordinatesServiceInterface $coordinatesService, DungeonRoute $dungeonRoute, Arrow $arrow): array
    {
        return [
            'model_data' => $arrow->polyline?->getCoordinatesData(
                $coordinatesService,
                $dungeonRoute->getMappingVersionOrFail(),
                $arrow->floor,
            ),
        ];
    }

    /**
     * @throws Throwable
     */
    public function delete(
        Request                   $request,
        MapObjectServiceInterface $mapObjectService,
        DungeonRoute              $dungeonRoute,
        Arrow                     $arrow,
    ): Response {
        if (!$mapObjectService->deleteMapObject($arrow, $dungeonRoute, $request->user())) {
            throw new ModelNotPersistedException(__('controller.arrow.error.unable_to_delete_arrow'));
        }

        return response()->noContent();
    }
}
