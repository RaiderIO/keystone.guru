<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\MountableArea\MountableAreaFormRequest;
use App\Models\Mapping\MappingVersion;
use App\Models\MountableArea;
use App\Service\MapObject\MapObjectServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class AjaxMountableAreaController extends Controller
{
    /**
     * @throws Throwable
     */
    public function store(
        MountableAreaFormRequest  $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        ?MountableArea            $mountableArea = null,
    ): MountableArea {
        return $mapObjectService->saveMapObject(MountableArea::class, $mountableArea, $request->validated(), $mappingVersion, null, $request->user());
    }

    /**
     * @throws Throwable
     */
    public function delete(
        Request                   $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        MountableArea             $mountableArea,
    ): Response {
        $mapObjectService->deleteMapObject($mountableArea, null, $request->user());

        return response()->noContent();
    }
}
