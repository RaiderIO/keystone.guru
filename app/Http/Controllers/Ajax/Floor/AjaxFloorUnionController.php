<?php

namespace App\Http\Controllers\Ajax\Floor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Floor\FloorUnionFormRequest;
use App\Models\Floor\FloorUnion;
use App\Models\Mapping\MappingVersion;
use App\Service\MapObject\MapObjectServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class AjaxFloorUnionController extends Controller
{
    /**
     * @throws Throwable
     */
    public function store(
        FloorUnionFormRequest     $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        ?FloorUnion               $floorUnion = null,
    ): FloorUnion {
        return $mapObjectService->saveMapObject(FloorUnion::class, $floorUnion, $request->validated(), $mappingVersion, null, $request->user());
    }

    /**
     * @throws Throwable
     */
    public function delete(
        Request                   $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        FloorUnion                $floorUnion,
    ): Response {
        $mapObjectService->deleteMapObject($floorUnion, null, $request->user());

        return response()->noContent();
    }
}
