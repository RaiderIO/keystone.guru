<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\EnemyPack\EnemyPackFormRequest;
use App\Models\EnemyPack;
use App\Models\Mapping\MappingVersion;
use App\Service\MapObject\MapObjectServiceInterface;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class AjaxEnemyPackController extends Controller
{
    /**
     * @throws Throwable
     */
    public function store(
        EnemyPackFormRequest      $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        ?EnemyPack                $enemyPack = null,
    ): EnemyPack {
        return $mapObjectService->saveMapObject(EnemyPack::class, $enemyPack, $request->validated(), $mappingVersion, null, $request->user());
    }

    /**
     * @throws Throwable
     */
    public function delete(
        Request                   $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        EnemyPack                 $enemyPack,
    ): Response {
        if (!$mapObjectService->deleteMapObject($enemyPack, null, $request->user())) {
            throw new Exception('Unable to delete pack!');
        }

        return response()->noContent();
    }
}
