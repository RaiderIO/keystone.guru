<?php

namespace App\Http\Controllers\Ajax;

use App\Exceptions\Model\ModelNotPersistedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Path\APIPathFormRequest;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Path;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MapObject\MapObjectServiceInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class AjaxPathController extends Controller
{
    /**
     * @throws Throwable
     */
    public function store(
        APIPathFormRequest        $request,
        MapObjectServiceInterface $mapObjectService,
        DungeonRoute              $dungeonRoute,
        ?Path                     $path = null,
    ): Path {
        return $mapObjectService->saveMapObject(Path::class, $path, $request->validated(), null, $dungeonRoute, $request->user());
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
     * @throws Throwable
     */
    public function delete(
        Request                   $request,
        MapObjectServiceInterface $mapObjectService,
        DungeonRoute              $dungeonRoute,
        Path                      $path,
    ): Response {
        if (!$mapObjectService->deleteMapObject($path, $dungeonRoute, $request->user())) {
            throw new ModelNotPersistedException(__('controller.path.error.unable_to_delete_path'));
        }

        return response()->noContent();
    }
}
