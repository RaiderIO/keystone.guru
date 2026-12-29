<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\DungeonFloorSwitchMarker\DungeonFloorSwitchMarkerFormRequest;
use App\Models\DungeonFloorSwitchMarker;
use App\Models\Mapping\MappingVersion;
use App\Service\MapObject\MapObjectServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class AjaxDungeonFloorSwitchMarkerController extends Controller
{
    /**
     * @throws Throwable
     */
    public function store(
        DungeonFloorSwitchMarkerFormRequest $request,
        MapObjectServiceInterface           $mapObjectService,
        MappingVersion                      $mappingVersion,
        ?DungeonFloorSwitchMarker           $dungeonFloorSwitchMarker = null,
    ): DungeonFloorSwitchMarker {
        return $mapObjectService->saveMapObject(DungeonFloorSwitchMarker::class, $dungeonFloorSwitchMarker, $request->validated(), $mappingVersion, null, $request->user());
    }

    /**
     * @throws Throwable
     */
    public function delete(
        Request                   $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        DungeonFloorSwitchMarker  $dungeonFloorSwitchMarker,
    ): Response {
        $mapObjectService->deleteMapObject($dungeonFloorSwitchMarker, null, $request->user());

        return response()->noContent();
    }
}
