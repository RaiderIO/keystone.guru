<?php

namespace App\Http\Controllers\Ajax\Floor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Floor\FloorUnionAreaFormRequest;
use App\Models\Floor\FloorUnionArea;
use App\Models\Mapping\MappingVersion;
use App\Service\MapObject\MapObjectServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class AjaxFloorUnionAreaController extends Controller
{
    /**
     * @throws Throwable
     */
    public function store(
        FloorUnionAreaFormRequest $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        ?FloorUnionArea           $floorUnionArea = null,
    ): FloorUnionArea {
        return $mapObjectService->saveMapObject(FloorUnionArea::class, $floorUnionArea, $request->validated(), $mappingVersion, null, $request->user());
    }

    /**
     * @throws Throwable
     */
    public function delete(
        Request                   $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        FloorUnionArea            $floorUnionArea,
    ): Response {
        $mapObjectService->deleteMapObject($floorUnionArea, null, $request->user());

        return response()->noContent();
    }
}
