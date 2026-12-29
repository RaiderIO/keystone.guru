<?php

namespace App\Service\MDT\Import;

use App\Logic\MDT\Data\MDTDungeon;
use App\Logic\MDT\Exception\ImportError;
use App\Logic\MDT\Exception\ImportWarning;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemies\EnemySeasonalType;
use App\Models\Enemy;
use App\Models\KillZone\KillZone;
use App\Models\Mapping\MapObjectTeeming;
use App\Models\Npc\NpcEnemyForces;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneEnemyRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneSpellRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcEnemyForcesRepositoryInterface;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MDT\Import\Traits\AppliesMdtCloneIndexHack;
use App\Service\MDT\Import\Traits\NormalizesMdtColor;
use App\Service\MDT\Logging\MDTImportStringServiceLoggingInterface;
use App\Service\MDT\Models\ImportStringPulls;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PullImporter
{
    use AppliesMdtCloneIndexHack;
    use NormalizesMdtColor;

    public function __construct(
        private readonly CacheServiceInterface                  $cacheService,
        private readonly CoordinatesServiceInterface            $coordinatesService,
        private readonly DungeonRouteRepositoryInterface        $dungeonRouteRepository,
        private readonly KillZoneRepositoryInterface            $killZoneRepository,
        private readonly KillZoneEnemyRepositoryInterface       $killZoneEnemyRepository,
        private readonly KillZoneSpellRepositoryInterface       $killZoneSpellRepository,
        private readonly NpcEnemyForcesRepositoryInterface      $npcEnemyForcesRepository,
        private readonly MDTImportStringServiceLoggingInterface $log,
    ) {
    }

    /**
     * Parse the $decoded['value']['pulls'] value and save the result in the ImportStringPulls object.
     *
     *
     * @throws \App\Logic\MDT\Exception\InvalidMDTDungeonException
     * @throws InvalidArgumentException
     */
    public function parseValuePulls(
        ImportStringPulls $importStringPulls,
    ): ImportStringPulls {
        if (count($importStringPulls->getMdtPulls()) > config('keystoneguru.dungeon_route_limits.kill_zones')) {
            $importStringPulls->getErrors()->push(
                new ImportError(
                    __('services.mdt.io.import_string.category.pulls'),
                    __('services.mdt.io.import_string.limit_reached_pulls', ['limit' => config('keystoneguru.dungeon_route_limits.kill_zones')]),
                ),
            );
        }

        $floors = $importStringPulls->getDungeon()->floors;
        /** @var Collection<int, Enemy> $enemies */
        $enemies = $importStringPulls->getMappingVersion()->enemies->each(static function (Enemy $enemy) {
            $enemy->npc_id = $enemy->mdt_npc_id ?? $enemy->npc_id;
        });

        // Group so that we pre-process the list once and fetch a grouped list later to greatly improve performance
        $enemiesByNpcId      = $enemies->groupBy('npc_id');
        $enemyForcesByNpcIds = $this->npcEnemyForcesRepository->getByMappingVersionKeyedByNpcId($importStringPulls->getMappingVersion());

        // Fetch all enemies of this dungeon
        $mdtEnemies = new MDTDungeon($this->cacheService, $this->coordinatesService, $importStringPulls->getDungeon())
            ->getClonesAsEnemies($importStringPulls->getMappingVersion(), $floors);
        // Group so that we pre-process the list once and fetch a grouped list later to greatly improve performance
        $mdtEnemiesByMdtNpcIndex = $mdtEnemies->groupBy('mdt_npc_index');

        // For each pull the user created
        $newPullIndex = 1;
        foreach ($importStringPulls->getMdtPulls() as $pullIndex => $pull) {
            // Keep track of KillZone attributes
            $killZoneAttributes = [
                'index'           => $newPullIndex,
                'killZoneEnemies' => [],
                'spells'          => [],
            ];

            // The amount of enemies selected in MDT pull
            $totalEnemiesSelected = 0;
            // The amount of enemies that we actually matched with
            $totalEnemiesMatched = 0;
            // If the pull was empty because all enemies in it were skipped based on seasonal index
            $seasonalIndexSkip = false;

            try {
                // For each NPC that is killed in this pull (and their clones)
                foreach ($pull as $mdtNpcIndex => $mdtClones) {
                    $this->parseMdtNpcClonesInPull(
                        $importStringPulls,
                        $mdtEnemiesByMdtNpcIndex,
                        $enemiesByNpcId,
                        $enemyForcesByNpcIds,
                        $totalEnemiesSelected,
                        $totalEnemiesMatched,
                        $seasonalIndexSkip,
                        $killZoneAttributes,
                        $newPullIndex,
                        $mdtNpcIndex,
                        $mdtClones,
                    );
                }

                // If the pull never contained any enemies at all, completely skip it
                if ($totalEnemiesSelected === 0) {
                    continue;
                }

                // Don't throw this warning if we skipped things because they were not part of the seasonal index we're importing
                // Also don't throw it if the pull is simply empty in MDT, then just import an empty pull for consistency
                if (!$seasonalIndexSkip && $totalEnemiesMatched === 0) {
                    throw new ImportWarning(
                        sprintf(__('services.mdt.io.import_string.category.pull'), $newPullIndex),
                        __('services.mdt.io.import_string.unable_to_find_enemies_pull_skipped'),
                        ['details' => __('services.mdt.io.import_string.unable_to_find_enemies_pull_skipped_details')],
                    );
                }

                // Save the attributes of this killzone
                $importStringPulls->addKillZoneAttributes($killZoneAttributes);

                $newPullIndex++;
            } catch (ImportWarning $warning) {
                $importStringPulls->getWarnings()->push($warning);
            }
        }

        return $importStringPulls;
    }

    /**
     * @param Collection<int|string, Collection<int, Enemy>> $mdtEnemiesByMdtNpcIndex
     * @param Collection<int|string, Collection<int, Enemy>> $enemiesByNpcId
     * @param Collection<int, NpcEnemyForces>                $enemyForcesByNpcIds
     * @param array<string, mixed>                           $killZoneAttributes
     * @param string|array<int, mixed>                       $mdtNpcClones
     */
    private function parseMdtNpcClonesInPull(
        ImportStringPulls $importStringPulls,
        Collection        $mdtEnemiesByMdtNpcIndex,
        Collection        $enemiesByNpcId,
        Collection        $enemyForcesByNpcIds,
        int               &               $totalEnemiesSelected,
        int               &               $totalEnemiesMatched,
        bool              &              $seasonalIndexSkip,
        array             &             $killZoneAttributes,
        int               $newPullIndex,
        string            $mdtNpcIndex,
                          $mdtNpcClones,
    ): bool {
        if ($mdtNpcIndex === 'color') {
            // Null lets the kill zone fall back to a random colour when it's created
            $killZoneAttributes['color'] = $this->normalizeMdtColor($mdtNpcClones, null);

            return false;
        } // Numeric means it's an index of the dungeon's NPCs, if it isn't numeric skip to the next pull
        elseif (!is_numeric($mdtNpcIndex) || !is_array($mdtNpcClones)) {
            return false;
        }

        $seasonalIndexSkip = false;
        $npcIndex          = (int)$mdtNpcIndex;
        $mdtClones         = $mdtNpcClones;

        $totalEnemiesSelected = (int)($totalEnemiesSelected + count($mdtClones));
        // Only if filled
        foreach ($mdtClones as $index => $cloneIndex) {
            // This comes in through as a double, cast to int
            $cloneIndex = (int)$cloneIndex;

            $cloneIndex = $this->applyDungeonCloneIndexHack($importStringPulls->getDungeon(), $npcIndex, $cloneIndex);

            // Find the matching enemy of the clones
            $mdtEnemy   = null;
            $isEmissary = false;
            if ($mdtEnemiesByMdtNpcIndex->has($npcIndex)) {
                foreach ($mdtEnemiesByMdtNpcIndex->get($npcIndex) ?? [] as $mdtEnemyCandidate) {
                    // Skip Emissaries (Season 3), season is over
                    if ($isEmissary = in_array($mdtEnemyCandidate->npc_id, [
                        155432,
                        155433,
                        155434,
                    ])) {
                        break;
                    }

                    /** @var Enemy $mdtEnemyCandidate */
                    if ($mdtEnemyCandidate->mdt_id === $cloneIndex) {
                        // Found it
                        $mdtEnemy = $mdtEnemyCandidate;

                        break;
                    }
                }
            }

            // No matching MDT enemy found - skip to the next enemy
            if ($mdtEnemy === null) {
                if (!$isEmissary) {
                    $importStringPulls->getWarnings()->push(new ImportWarning(
                        sprintf(__('services.mdt.io.import_string.category.pull'), $newPullIndex),
                        sprintf(__('services.mdt.io.import_string.unable_to_find_mdt_enemy_for_clone_index'), $cloneIndex, $npcIndex),
                        ['details' => __('services.mdt.io.import_string.unable_to_find_mdt_enemy_for_clone_index_details')],
                    ));
                }

                continue;
            }

            // We now know the MDT enemy that the user was trying to import. However, we need to know
            // our own enemy. Thus, try to find the enemy in our list which has the same npc_id and mdt_id.
            $enemy = null;
            // Only if we have the npc assigned at all
            if ($mdtEnemy->npc_id !== null && $enemiesByNpcId->has($mdtEnemy->npc_id)) {
                foreach ($enemiesByNpcId->get($mdtEnemy->npc_id) ?? [] as $enemyCandidate) {
                    /** @var Enemy $enemyCandidate */
                    if ($enemyCandidate->mdt_id === $mdtEnemy->mdt_id) {
                        $enemy = $enemyCandidate;
                        break;
                    }
                }
            }

            if ($enemy === null) {
                // Teeming is gone, and its enemies have not always been mapped on purpose. So if we cannot find a Teeming enemy
                // we can skip this warning as to not alert people to something that shouldn't be there in the first place
                // Secondly, MDT does something weird with shrouded enemies. It has both the normal enemy and a shrouded infiltrator
                // mapped. The shrouded infiltrator is what you kill in MDT, but the normal enemy is somehow put in other pulls.
                // Since an enemy on my side can only be mapped to one MDT enemy I now choose the Infiltrator and we can discard the other one.
                // The other enemy is marked as shrouded, so if we cannot find a shrouded normal mob we skip it and don't alert
                if (!$mdtEnemy->teeming && $mdtEnemy->seasonal_type !== EnemySeasonalType::Shrouded) {
                    $importStringPulls->getWarnings()->push(new ImportWarning(
                        sprintf(__('services.mdt.io.import_string.category.pull'), $newPullIndex),
                        sprintf(
                            __('services.mdt.io.import_string.unable_to_find_kg_equivalent_for_mdt_enemy'),
                            $mdtEnemy->mdt_id,
                            __($mdtEnemy->npc->name ?? ''),
                            $mdtEnemy->npc_id,
                        ),
                        ['details' => __('services.mdt.io.import_string.unable_to_find_kg_equivalent_for_mdt_enemy_details')],
                    ));
                }

                continue;
            }

            // Don't add any teeming enemies
            if (!$importStringPulls->isRouteTeeming() && $enemy->teeming === MapObjectTeeming::Visible) {
                continue;
            }

            // Skip mdt placeholders - we found it, great, but we don't show this on our mapping so get rid of it
            if ($enemy->seasonal_type === EnemySeasonalType::MdtPlaceholder) {
                continue;
            }

            // Skip enemies that don't belong to our current seasonal index
            if ($enemy->seasonal_index !== null && $enemy->seasonal_index !== $importStringPulls->getSeasonalIndex()) {
                $seasonalIndexSkip = true;

                continue;
            }

            $killZoneAttributes['killZoneEnemies'][] = [
                'npc_id'   => $enemy->npc_id,
                'mdt_id'   => $enemy->mdt_id,
                'enemy_id' => $enemy->id,
                // Cache for the hasFinalBoss check below - it's slow otherwise
                'enemy' => $enemy,
            ];

            // Keep track of our enemy forces
            if ($enemy->seasonal_type === EnemySeasonalType::Shrouded) {
                $importStringPulls->addEnemyForces($importStringPulls->getMappingVersion()->enemy_forces_shrouded);
            } elseif ($enemy->seasonal_type === EnemySeasonalType::ShroudedZulGamux) {
                $importStringPulls->addEnemyForces($importStringPulls->getMappingVersion()->enemy_forces_shrouded_zul_gamux);
            } else {
                /** @var NpcEnemyForces|null $npcEnemyForces */
                $npcEnemyForces = $enemyForcesByNpcIds->get($enemy->npc?->id);

                if ($npcEnemyForces !== null) {
                    // enemy_forces_teeming may be null (no teeming-specific override for this NPC) - fall back
                    // to the regular value, matching the IFNULL(enemy_forces_teeming, enemy_forces) convention
                    // used everywhere else this column is read (e.g. KillZone::getSkippableEnemyForces()).
                    $importStringPulls->addEnemyForces(
                        $importStringPulls->isRouteTeeming() ?
                            $npcEnemyForces->enemy_forces_teeming ?? $npcEnemyForces->enemy_forces :
                            $npcEnemyForces->enemy_forces,
                    );
                } else {
                    $this->log->parseMdtNpcClonesInPullEnemyForcesNotFound(npcId: $enemy->npc?->id);
                }
            }

            $totalEnemiesMatched++;
        }

        return true;
    }

    public function applyPullsToDungeonRoute(ImportStringPulls $importStringPulls, DungeonRoute $dungeonRoute): void
    {
        DB::transaction(fn() => $this->doApplyPullsToDungeonRoute($importStringPulls, $dungeonRoute), 3);
    }

    private function doApplyPullsToDungeonRoute(ImportStringPulls $importStringPulls, DungeonRoute $dungeonRoute): void
    {
        $enemyForces = $importStringPulls->getEnemyForces();

        // Written through the repository rather than $dungeonRoute->update(): Eloquent's dirty
        // tracking survives a transaction rollback, so on a retry the in-memory attribute already
        // holds the target value, the model counts as clean, and update() would issue no SQL at
        // all - silently losing this write while the rest of the body re-ran fine (#4250).
        $this->dungeonRouteRepository->updateEnemyForces($dungeonRoute, $enemyForces);
        $dungeonRoute->enemy_forces = $enemyForces;

        $killZones       = [];
        $killZoneEnemies = [];
        $killZoneSpells  = [];
        foreach ($importStringPulls->getKillZoneAttributes() as $killZoneAttributes) {
            $killZones[] = [
                'dungeon_route_id' => $dungeonRoute->id,
                'color'            => $killZoneAttributes['color'] ?? randomHexColorNoMapColors(),
                'description'      => $killZoneAttributes['description'] ?? null,
                'index'            => $killZoneAttributes['index'],
            ];
            $killZoneEnemies[$killZoneAttributes['index']] = $killZoneAttributes['killZoneEnemies'];
            $killZoneSpells[$killZoneAttributes['index']]  = $killZoneAttributes['spells'];
        }

        $this->killZoneRepository->insert($killZones);
        $dungeonRoute->load(['killZones']);

        // For each of the saved killzones, assign the enemies
        $flatKillZoneEnemies = [];
        foreach ($dungeonRoute->killZones as $killZone) {
            foreach ($killZoneEnemies[$killZone->index] as $killZoneEnemy) {
                $killZoneEnemy['kill_zone_id'] = $killZone->id;
                unset($killZoneEnemy['enemy']);
                $flatKillZoneEnemies[] = $killZoneEnemy;
            }
        }

        $this->killZoneEnemyRepository->insert($flatKillZoneEnemies);

        // For each of the saved spells, assign the enemies
        $flatKillZoneSpells = [];
        foreach ($dungeonRoute->killZones as $killZone) {
            foreach ($killZoneSpells[$killZone->index] as $killZoneSpell) {
                $killZoneSpell['kill_zone_id'] = $killZone->id;
                $flatKillZoneSpells[]          = $killZoneSpell;
            }
        }

        $this->killZoneSpellRepository->insert($flatKillZoneSpells);
    }
}
