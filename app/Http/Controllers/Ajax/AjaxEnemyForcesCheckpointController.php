<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\EnemyForcesCheckpoint\EnemyForcesCheckpointFormRequest;
use App\Models\EnemyForcesCheckpoint;
use App\Models\Mapping\MappingVersion;
use App\Service\MapObject\MapObjectServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class AjaxEnemyForcesCheckpointController extends Controller
{
    /**
     * @throws Throwable
     */
    public function store(
        EnemyForcesCheckpointFormRequest $request,
        MapObjectServiceInterface        $mapObjectService,
        MappingVersion                   $mappingVersion,
        ?EnemyForcesCheckpoint           $enemyForcesCheckpoint = null,
    ): EnemyForcesCheckpoint {
        return $mapObjectService->saveMapObject(EnemyForcesCheckpoint::class, $enemyForcesCheckpoint, $request->validated(), $mappingVersion, null, $request->user());
    }

    /**
     * @throws Throwable
     */
    public function delete(
        Request                   $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        EnemyForcesCheckpoint     $enemyForcesCheckpoint,
    ): Response {
        $mapObjectService->deleteMapObject($enemyForcesCheckpoint, null, $request->user());

        return response()->noContent();
    }
}
