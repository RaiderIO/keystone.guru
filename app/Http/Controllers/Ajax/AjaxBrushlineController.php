<?php

namespace App\Http\Controllers\Ajax;

use App\Exceptions\Model\ModelNotPersistedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Brushline\APIBrushlineFormRequest;
use App\Models\Brushline;
use App\Models\DungeonRoute\DungeonRoute;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MapObject\MapObjectServiceInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class AjaxBrushlineController extends Controller
{
    /**
     * @throws Throwable
     */
    public function store(
        APIBrushlineFormRequest   $request,
        MapObjectServiceInterface $mapObjectService,
        DungeonRoute              $dungeonRoute,
        ?Brushline                $brushline = null,
    ): Brushline {
        return $mapObjectService->saveMapObject(Brushline::class, $brushline, $request->validated(), null, $dungeonRoute, $request->user());
    }

    /**
     * Returns the coordinate data that was dropped from the brushline-changed broadcast (#3909) -
     * collaborating clients call this after receiving that event instead.
     *
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function show(CoordinatesServiceInterface $coordinatesService, DungeonRoute $dungeonRoute, Brushline $brushline): array
    {
        return [
            'model_data' => $brushline->polyline?->getCoordinatesData(
                $coordinatesService,
                $dungeonRoute->getMappingVersionOrFail(),
                $brushline->floor,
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
        Brushline                 $brushline,
    ): Response {
        if (!$mapObjectService->deleteMapObject($brushline, $dungeonRoute, $request->user())) {
            throw new ModelNotPersistedException(__('controller.brushline.error.unable_to_delete_brushline'));
        }

        return response()->noContent();
    }
}
