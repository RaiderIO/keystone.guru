<?php

namespace App\Http\Controllers\Ajax;

use App\Exceptions\Model\ModelNotPersistedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\MapText\MapTextFormRequest;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\MapText;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MapObject\MapObjectServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class AjaxMapTextController extends Controller
{
    /**
     * @throws Throwable
     */
    public function store(
        MapTextFormRequest        $request,
        MapObjectServiceInterface $mapObjectService,
        DungeonRoute              $dungeonRoute,
        ?MapText                  $mapText = null,
    ): MapText {
        return $mapObjectService->saveMapObject(MapText::class, $mapText, $request->validated(), null, $dungeonRoute, $request->user());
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
     * @throws Throwable
     */
    public function delete(
        Request                   $request,
        MapObjectServiceInterface $mapObjectService,
        DungeonRoute              $dungeonRoute,
        MapText                   $mapText,
    ): Response {
        if (!$mapObjectService->deleteMapObject($mapText, $dungeonRoute, $request->user())) {
            throw new ModelNotPersistedException(__('controller.map_text.error.unable_to_delete_map_text'));
        }

        return response()->noContent();
    }
}
