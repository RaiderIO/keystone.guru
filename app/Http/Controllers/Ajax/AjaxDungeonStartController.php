<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\DungeonStart\DungeonStartFormRequest;
use App\Models\DungeonStart;
use App\Models\Mapping\MappingVersion;
use App\Service\MapObject\MapObjectServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class AjaxDungeonStartController extends Controller
{
    /**
     * @throws Throwable
     */
    public function store(
        DungeonStartFormRequest   $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        ?DungeonStart             $dungeonStart = null,
    ): DungeonStart {
        return $mapObjectService->saveMapObject(DungeonStart::class, $dungeonStart, $request->validated(), $mappingVersion, null, $request->user())
            ->append(DungeonStart::DESTINATION_ATTRIBUTES);
    }

    /**
     * @throws Throwable
     */
    public function delete(
        Request                   $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        DungeonStart              $dungeonStart,
    ): Response {
        $mapObjectService->deleteMapObject($dungeonStart, null, $request->user());

        return response()->noContent();
    }
}
