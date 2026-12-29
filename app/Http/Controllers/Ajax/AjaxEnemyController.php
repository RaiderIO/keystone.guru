<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\Enemy\APIEnemyFormRequest;
use App\Http\Requests\Enemy\APIEnemyRaidMarkerFormRequest;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteEnemyRaidMarker;
use App\Models\Enemy;
use App\Models\Mapping\MappingVersion;
use App\Models\RaidMarker;
use App\Service\MapObject\MapObjectServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class AjaxEnemyController extends Controller
{
    /**
     * @throws Throwable
     */
    public function store(
        APIEnemyFormRequest       $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        ?Enemy                    $enemy = null,
    ): Enemy {
        $validated = $request->validated();

        $validated['kill_priority'] = in_array((int)$validated['kill_priority'], [
            0,
            -1,
        ]) ? null : (int)$validated['kill_priority'];

        return $mapObjectService->saveMapObject(Enemy::class, $enemy, $validated, $mappingVersion, null, $request->user());
    }

    /**
     * @return array{key: string}
     */
    public function setRaidMarker(APIEnemyRaidMarkerFormRequest $request, DungeonRoute $dungeonRoute, Enemy $enemy): array
    {
        $raidMarkerKey = $request->validated('raid_marker_key') ?? '';
        $npcId         = $enemy->getMdtNpcId();

        // The npc_id/mdt_id identity is durable across a mapping version upgrade, but it is NOT
        // guaranteed unique within one - a small number of NPCs are placed twice under the same
        // MDT clone index. Only match/delete by identity when it currently resolves to exactly
        // this one enemy in the route's mapping version; otherwise a sibling enemy's marker could
        // be deleted. When ambiguous, fall back to matching this exact enemy_id only - the rare
        // cost is a stale marker row surviving an upgrade for an already-rare duplicate identity,
        // instead of ever risking another enemy's marker.
        $identityIsUnique = Enemy::where('mapping_version_id', $dungeonRoute->mapping_version_id)
            ->whereRaw('COALESCE(mdt_npc_id, npc_id) = ?', [$npcId])
            ->where(function (Builder $query) use ($enemy): void {
                if ($enemy->mdt_id === null) {
                    $query->whereNull('mdt_id');
                } else {
                    $query->where('mdt_id', $enemy->mdt_id);
                }
            })
            ->count() === 1;

        DungeonRouteEnemyRaidMarker::where('dungeon_route_id', $dungeonRoute->id)
            ->where(function (Builder $query) use ($enemy, $npcId, $identityIsUnique): void {
                $query->where('enemy_id', $enemy->id);

                if ($identityIsUnique) {
                    $query->orWhere(function (Builder $query) use ($npcId, $enemy): void {
                        $query->where('npc_id', $npcId)->where('mdt_id', $enemy->mdt_id);
                    });
                }
            })
            ->delete();

        // Create a new one, if the user didn't just want to clear it
        if (!empty($raidMarkerKey)) {
            DungeonRouteEnemyRaidMarker::create([
                'dungeon_route_id' => $dungeonRoute->id,
                'raid_marker_id'   => RaidMarker::ALL[$raidMarkerKey],
                'npc_id'           => $npcId,
                'mdt_id'           => $enemy->mdt_id,
                'enemy_id'         => $enemy->id,
            ]);

            $result = ['key' => $raidMarkerKey];
        } else {
            $result = ['key' => ''];
        }

        return $result;
    }

    /**
     * @throws Throwable
     */
    public function delete(
        Request                   $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        Enemy                     $enemy,
    ): Response {
        $mapObjectService->deleteMapObject($enemy, null, $request->user());

        return response()->noContent();
    }
}
