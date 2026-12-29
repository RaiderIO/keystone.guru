<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\DungeonTransport\DungeonTransportFormRequest;
use App\Models\DungeonTransport;
use App\Models\Mapping\MappingVersion;
use App\Service\MapObject\MapObjectServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class AjaxDungeonTransportController extends Controller
{
    /**
     * @throws Throwable
     */
    public function store(
        DungeonTransportFormRequest $request,
        MapObjectServiceInterface   $mapObjectService,
        MappingVersion              $mappingVersion,
        ?DungeonTransport           $dungeonTransport = null,
    ): DungeonTransport {
        return $mapObjectService->saveMapObject(DungeonTransport::class, $dungeonTransport, $request->validated(), $mappingVersion, null, $request->user());
    }

    /**
     * @throws Throwable
     */
    public function delete(
        Request                   $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        DungeonTransport          $dungeonTransport,
    ): Response {
        $mapObjectService->deleteMapObject($dungeonTransport, null, $request->user());

        return response()->noContent();
    }
}
