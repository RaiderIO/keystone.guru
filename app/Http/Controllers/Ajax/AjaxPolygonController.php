<?php

namespace App\Http\Controllers\Ajax;

use App\Exceptions\Model\ModelNotPersistedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Polygon\APIPolygonFormRequest;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Polygon;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MapObject\MapObjectServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class AjaxPolygonController extends Controller
{
    /**
     * @throws Throwable
     */
    public function store(
        APIPolygonFormRequest     $request,
        MapObjectServiceInterface $mapObjectService,
        DungeonRoute              $dungeonRoute,
        ?Polygon                  $polygon = null,
    ): Polygon {
        return $mapObjectService->saveMapObject(Polygon::class, $polygon, $request->validated(), null, $dungeonRoute, $request->user());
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
     * @throws Throwable
     */
    public function delete(
        Request                   $request,
        MapObjectServiceInterface $mapObjectService,
        DungeonRoute              $dungeonRoute,
        Polygon                   $polygon,
    ): Response {
        if (!$mapObjectService->deleteMapObject($polygon, $dungeonRoute, $request->user())) {
            throw new ModelNotPersistedException(__('controller.polygon.error.unable_to_delete_polygon'));
        }

        return response()->noContent();
    }
}
