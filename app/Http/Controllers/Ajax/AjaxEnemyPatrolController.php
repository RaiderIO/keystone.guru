<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\EnemyPatrol\EnemyPatrolFormRequest;
use App\Models\EnemyPatrol;
use App\Models\Mapping\MappingVersion;
use App\Service\MapObject\MapObjectServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class AjaxEnemyPatrolController extends Controller
{
    /**
     * @throws Throwable
     */
    public function store(
        EnemyPatrolFormRequest    $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        ?EnemyPatrol              $enemyPatrol = null,
    ): EnemyPatrol {
        return $mapObjectService->saveMapObject(
            EnemyPatrol::class,
            $enemyPatrol,
            array_merge($request->validated(), [
                // Ensure we keep the mdt polyline ID if it was set
                'mdt_polyline_id' => $enemyPatrol?->mdt_polyline_id,
            ]),
            $mappingVersion,
            null,
            $request->user(),
        );
    }

    /**
     * @throws Throwable
     */
    public function delete(
        Request                   $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        EnemyPatrol               $enemyPatrol,
    ): Response {
        $mapObjectService->deleteMapObject($enemyPatrol, null, $request->user());

        return response()->noContent();
    }
}
