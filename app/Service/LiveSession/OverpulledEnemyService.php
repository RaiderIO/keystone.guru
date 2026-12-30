<?php

namespace App\Service\LiveSession;

use App\Models\KillZone\KillZone;
use App\Models\LiveSession\LiveSession;
use App\Models\LiveSession\LiveSessionEnemyStateType;
use App\Service\Cache\CacheServiceInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class OverpulledEnemyService implements OverpulledEnemyServiceInterface
{
    public function __construct(
        private readonly LiveSessionCombatStateServiceInterface $combatStateService,
        private readonly CacheServiceInterface                  $cacheService,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function getRouteCorrection(LiveSession $liveSession): DungeonRouteCorrection
    {
        $dungeonRouteCorrection = new DungeonRouteCorrection($liveSession);

        // Select a list of ordered kill zones based on overpulled enemies for this live session
        // While illogical, someone can say they overpulled enemy abc on pull 24, but then say they also overpulled
        // enemy xyz on pull 23. The orders in the live_session_overpulled_enemies table cannot be trusted since it'd return (24, 23)
        // which will then throw a spanner in the works when trying to determine obsolete enemies
        $overpulledEnemyForces = $this->getOverpulledEnemyForces($liveSession);

        if ($overpulledEnemyForces->isNotEmpty()) {
            // Enemies that have actually been killed can never be marked obsolete (you cannot "skip" an
            // enemy you already killed). Excluding them keeps the correction budget honest and forces the
            // algorithm to keep looking further down the route for genuinely-skippable replacements.
            // The same goes for the enemies a viewer chose to keep.
            $unskippableEnemyIds = $this->combatStateService->getEnemyIdsPerState(
                $liveSession,
                [LiveSessionEnemyStateType::Killed, LiveSessionEnemyStateType::Kept],
            )->flatten()->flip();

            $tooMuchEnemyForces = $liveSession->dungeonRoute->getEnemyForcesTooMuch();

            // Start with the first mistake that was made and work on trying to reduce the value of this until it is 0 or lower
            $enemyForcesLeftToCorrect = $tooMuchEnemyForces;

            // Every overpulled pull walks the same later pulls again
            /** @var array<int, Collection<int, stdClass>> $skippableEnemyForcesByKillZoneId */
            $skippableEnemyForcesByKillZoneId = [];

            // Get the first overpulled enemy forces we should take into account. Contains a kill zone and the enemies
            // that were killed during/after that kill zone, but shouldn't have
            foreach ($overpulledEnemyForces as $overpulledEnemyForce) {
                // We should now also take into account the new enemy forces that were overpulled
                $enemyForcesLeftToCorrect += $overpulledEnemyForce['enemy_forces'];

                // All the killzones that we can potentially take enemies from
                /** @var Collection<int, KillZone> $availableKillZones */
                $availableKillZones = $liveSession->dungeonRoute->killZones()
                    ->where('index', '>', $overpulledEnemyForce['kill_zone']->index)
                    ->get();

                // Loop over all available kill zones from which we can still potentially subtract enemy forces
                foreach ($availableKillZones as $availableKillZone) {
                    $availableKillZone->setRelation('dungeonRoute', $liveSession->dungeonRoute);

                    $skippableEnemyForcesByKillZoneId[$availableKillZone->id] ??= $availableKillZone
                        ->getSkippableEnemyForces($liveSession->dungeonRoute->teeming)
                        ->reject(static fn($row) => $unskippableEnemyIds->has($row->enemy_id));

                    // An enemy an earlier overpull already made obsolete has no enemy forces left to give
                    $obsoleteEnemyIds     = $dungeonRouteCorrection->getObsoleteEnemies()->flip();
                    $skippableEnemyForces = $skippableEnemyForcesByKillZoneId[$availableKillZone->id]
                        ->reject(static fn($row) => $obsoleteEnemyIds->has($row->enemy_id));

                    // Contains a list of enemies, grouped by pack, with one group for all enemies that are not assigned to a pack
                    $groupedBy = $skippableEnemyForces->groupBy('enemy_pack_id')->sortDesc();

                    foreach ($groupedBy as $enemies) {
                        /** @var Collection<int, mixed> $enemies */
                        $enemies = $enemies->sortByDesc(static fn($row) => $row->enemy_forces);

                        if ($enemies->firstOrFail()->enemy_pack_id === null) {
                            foreach ($enemies as $enemy) {
                                // Can skip each enemy individually here
                                if ($enemyForcesLeftToCorrect >= $enemy->enemy_forces) {
                                    $enemyForcesLeftToCorrect -= $enemy->enemy_forces;
                                    $dungeonRouteCorrection->addObsoleteEnemy($enemy->enemy_id);
                                }
                            }

                            // Enemies without a pack are individual enemies, so they are never skipped as a whole pack
                            continue;
                        }

                        // We need to check if we can skip all the enemies in the upcoming pack
                        $totalEnemyForcesInPack = $enemies->sum(static fn($row) => $row->enemy_forces);

                        // If we can safely skip this entire pack
                        if ($enemyForcesLeftToCorrect >= $totalEnemyForcesInPack) {
                            $enemyForcesLeftToCorrect -= $totalEnemyForcesInPack;

                            // Let the user know that we no longer need these enemies
                            $dungeonRouteCorrection->addObsoleteEnemies($enemies->pluck('enemy_id'));
                        }
                    }
                }
            }

            // Correct the new enemy forces for the route - subtract the $tooMuchEnemyForces since we already corrected for them
            $dungeonRouteCorrection->setEnemyForces(($liveSession->dungeonRoute->enemy_forces - $tooMuchEnemyForces) + $enemyForcesLeftToCorrect);
        }

        return $dungeonRouteCorrection;
    }

    /**
     * {@inheritDoc}
     */
    public function withOverpullLock(LiveSession $liveSession, callable $callable): mixed
    {
        return $this->cacheService->lock(
            sprintf('live-session-overpulls-%d', $liveSession->id),
            $callable,
            (int)config('keystoneguru.live_sessions.overpull_lock_wait_seconds'),
        );
    }

    /**
     * @return Collection<int, array{kill_zone: KillZone, enemy_forces: int}>
     */
    private function getOverpulledEnemyForces(LiveSession $liveSession): Collection
    {
        // DB::select returns stdClass rows (kill_zones.* + the aggregated enemy_forces alias), not KillZone
        // models - id is nullable because the overpulled-enemies join may produce an empty (no result) row.
        /** @var array<int, object{id: int|null, enemy_forces: int}> $queryResult */
        $queryResult = DB::select('
                select `kill_zones`.*,
                       CAST(IFNULL(
                               IF(dungeon_routes.teeming = 1,
                                  SUM(
                                          IF(
                                                  enemies.enemy_forces_override_teeming IS NOT NULL,
                                                  enemies.enemy_forces_override_teeming,
                                                  IF(npc_enemy_forces.enemy_forces_teeming >= 0, npc_enemy_forces.enemy_forces_teeming, npc_enemy_forces.enemy_forces)
                                              )
                                      ),
                                  SUM(
                                          IF(
                                                  enemies.enemy_forces_override IS NOT NULL,
                                                  enemies.enemy_forces_override,
                                                  npc_enemy_forces.enemy_forces
                                              )
                                      )
                                   ), 0
                           ) AS SIGNED) as enemy_forces
                from `live_sessions`
                         left join `dungeon_routes` on `dungeon_routes`.`id` = `live_sessions`.`dungeon_route_id`
                         left join `live_session_overpulled_enemies` on `live_session_overpulled_enemies`.`live_session_id` = `live_sessions`.`id`
                         left join `kill_zones` on `kill_zones`.`id` = `live_session_overpulled_enemies`.`kill_zone_id`
                         left join `enemies` on `enemies`.`npc_id` = `live_session_overpulled_enemies`.`npc_id` AND `enemies`.`mdt_id` = `live_session_overpulled_enemies`.`mdt_id` AND `enemies`.`mapping_version_id` = `dungeon_routes`.`mapping_version_id`
                         left join `npcs` on `npcs`.`id` = `enemies`.`npc_id`
                         left join `npc_enemy_forces` on `npcs`.`id` = `npc_enemy_forces`.`npc_id` AND `dungeon_routes`.`mapping_version_id` = `npc_enemy_forces`.`mapping_version_id`
                where `live_sessions`.id = :id
                group by `live_sessions`.id, `kill_zones`.id, `kill_zones`.`index`
                order by `kill_zones`.`index`
            ', ['id' => $liveSession->id]);

        $result = collect();

        foreach ($queryResult as $killZone) {
            // Would mean no result
            if ($killZone->id !== null) {
                $result->push([
                    'kill_zone'    => new KillZone((array)$killZone),
                    'enemy_forces' => $killZone->enemy_forces,
                ]);
            }
        }

        return $result;
    }
}
