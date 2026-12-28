<?php

namespace App\Service\CombatLog\Builders;

use App;
use App\Dto\Request\CombatLog\Route\CombatLogRouteNpcRequestDto;
use App\Dto\Request\CombatLog\Route\CombatLogRouteRequestDto;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\Spell\KnownSpell;
use App\Models\Spell\Spell;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteAffixGroupRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\EnemyRepositoryInterface;
use App\Repositories\Interfaces\Floor\FloorRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneEnemyRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneSpellRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Service\CombatLog\Builders\Logging\CombatLogRouteDungeonRouteBuilderLoggingInterface;
use App\Service\CombatLog\Dtos\PullTiming;
use App\Service\CombatLog\Exceptions\DungeonNotSupportedException;
use App\Service\CombatLog\Models\ActivePull\ActivePull;
use App\Service\CombatLog\Models\ActivePull\ActivePullEnemy;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Override;
use Random\RandomException;

/**
 * Converts the NPC timeline from a CombatLogRouteRequestDto into kill zones by walking engaged/died events
 * in chronological order and grouping them into pulls using chain-pull detection.
 *
 * @author Wouter
 *
 * @since 24/06/2023
 */
class CombatLogRouteDungeonRouteBuilder extends DungeonRouteBuilder
{
    /**
     * A list of spell IDs that can be assigned to pulls through ARC. We really don't want to assign dozens of spells
     * to a single pull, so we limit it to a few that are actually useful.
     */
    private const array VALID_SPELL_IDS = [
        KnownSpell::Bloodlust->value,
        KnownSpell::Heroism->value,
        KnownSpell::TimeWarp->value,
        KnownSpell::FuryOfTheAspects->value,
        KnownSpell::AncientHysteria->value,
        KnownSpell::PrimalRage->value,
        KnownSpell::FeralHideDrums->value,
        KnownSpell::HarriersCry->value,
        KnownSpell::ShroudOfConcealment->value,
        KnownSpell::ControlUndead->value,
        KnownSpell::SubjugateDemon->value,
    ];

    private readonly CombatLogRouteDungeonRouteBuilderLoggingInterface $log;

    /** @var Collection<int, Spell> */
    protected Collection $validSpellsById;

    /** @var Collection<string, Collection<int, Floor>> */
    private Collection $floorsByDungeonAndUiMapId;

    /**
     * @throws DungeonNotSupportedException
     * @throws RandomException
     */
    public function __construct(
        private readonly SeasonServiceInterface           $seasonService,
        private readonly SeasonAffixGroupServiceInterface $seasonAffixGroupService,
        CoordinatesServiceInterface                       $coordinatesService,
        DungeonRouteRepositoryInterface                   $dungeonRouteRepository,
        DungeonRouteAffixGroupRepositoryInterface         $dungeonRouteAffixGroupRepository,
        KillZoneRepositoryInterface                       $killZoneRepository,
        KillZoneEnemyRepositoryInterface                  $killZoneEnemyRepository,
        KillZoneSpellRepositoryInterface                  $killZoneSpellRepository,
        EnemyRepositoryInterface                          $enemyRepository,
        NpcRepositoryInterface                            $npcRepository,
        protected readonly SpellRepositoryInterface       $spellRepository,
        protected readonly FloorRepositoryInterface       $floorRepository,
        protected readonly DungeonRepositoryInterface     $dungeonRepository,
        protected readonly CombatLogRouteRequestDto       $combatLogRoute,
        ?int                                              $userId = null,
    ) {
        $log = App::make(CombatLogRouteDungeonRouteBuilderLoggingInterface::class);

        parent::__construct(
            $coordinatesService,
            $dungeonRouteRepository,
            $killZoneRepository,
            $killZoneEnemyRepository,
            $killZoneSpellRepository,
            $enemyRepository,
            $npcRepository,
            $this->combatLogRoute->createDungeonRoute(
                $this->seasonService,
                $this->seasonAffixGroupService,
                $dungeonRouteRepository,
                $dungeonRouteAffixGroupRepository,
                $this->dungeonRepository,
                $userId,
            ),
            $log,
        );

        $this->validSpellsById           = $this->spellRepository->findAllById(collect(self::VALID_SPELL_IDS));
        $this->floorsByDungeonAndUiMapId = collect();

        /** @var CombatLogRouteDungeonRouteBuilderLoggingInterface $log */
        $this->log = $log;
    }

    public function build(): DungeonRoute
    {
        $this->buildKillZones();

        $this->buildFinished();

        return $this->dungeonRoute;
    }

    /**
     * When the pulls of the built route were fought according to the log, by pull index. Read from the finished pulls, so
     * that merged pulls are measured as the one pull they became. A pull without a logged engage and death, such as one
     * of only kills that a rule awarded, is left out.
     *
     * @return array<int, PullTiming>
     */
    public function getPullTimings(): array
    {
        /** @var array<int, int> $pullIndexByEnemyId */
        $pullIndexByEnemyId = [];
        foreach ($this->killZones as $killZone) {
            foreach ($killZone->getEnemies() as $enemy) {
                $pullIndexByEnemyId[$enemy->id] ??= $killZone->index;
            }
        }

        /** @var array<int, PullTiming> $result */
        $result = [];
        foreach ($this->combatLogRoute->getNpcs() as $npc) {
            $resolvedEnemy = $npc->getResolvedEnemy();
            $pullIndex     = $resolvedEnemy === null ? null : ($pullIndexByEnemyId[$resolvedEnemy->id] ?? null);
            if ($pullIndex === null || $npc->engagedAt === null || $npc->diedAt === null) {
                continue;
            }

            // Parsed from the raw strings: building the route shifts the cached getDiedAt() Carbon in place
            $engagedAt = Carbon::createFromFormat(CombatLogRouteRequestDto::DATE_TIME_FORMAT, $npc->engagedAt);
            $diedAt    = Carbon::createFromFormat(CombatLogRouteRequestDto::DATE_TIME_FORMAT, $npc->diedAt);
            if ($engagedAt === null || $diedAt === null) {
                continue;
            }

            $result[$pullIndex] = isset($result[$pullIndex]) ?
                $result[$pullIndex]->including($engagedAt, $diedAt) :
                new PullTiming($engagedAt, $diedAt);
        }

        return $result;
    }

    #[Override]
    protected function buildFinished(): void
    {
        $this->markChainedPulls();

        parent::buildFinished();
    }

    private function markChainedPulls(): void
    {
        $pullTimings = $this->getPullTimings();

        foreach ($this->killZones as $killZone) {
            $pullTiming         = $pullTimings[$killZone->index] ?? null;
            $previousPullTiming = $pullTimings[$killZone->index - 1] ?? null;

            if ($pullTiming !== null && $previousPullTiming !== null && $pullTiming->isChainedInto($previousPullTiming)) {
                $this->killZoneRepository->update($killZone, ['chained' => true]);
            }
        }
    }

    private function buildKillZones(): void
    {
        $lastDiedNpc = null;

        $filteredNpcs = $this->combatLogRoute->getNpcs()->filter(fn(
            CombatLogRouteNpcRequestDto $npc,
        ) => $this->validNpcIds->search((int)$npc->npcId) !== false);

        $npcEngagedEvents = $filteredNpcs->map(static fn(CombatLogRouteNpcRequestDto $npc) => [
            'type'      => 'engaged',
            'timestamp' => $npc->getEngagedAt(),
            'npc'       => $npc,
        ]);

        $npcDiedEvents = $filteredNpcs->map(static fn(CombatLogRouteNpcRequestDto $npc) => [
            'type' => 'died',
            // A bit of a hack - but prevent one-shot enemies from having their diedAt event
            // potentially come _before_ engagedAt event due to sorting
            'timestamp' => $npc->getDiedAt()->addSecond(),
            'npc'       => $npc,
        ]);

        $npcEngagedAndDiedEvents = $npcEngagedEvents
            ->merge($npcDiedEvents)
            ->sortBy(static function (array $event) {
                /** @var Carbon $timestamp */
                $timestamp = $event['timestamp'];

                return $timestamp->unix();
            });

        //        dd($npcEngagedAndDiedEvents->map(function (array $event) {
        //            /** @var Carbon $timestamp */
        //            $timestamp     = $event['timestamp'];
        //            $event['date'] = $timestamp->toDateTimeString();
        //            $event['guid'] = $event['npc']->spawnUid;
        //
        //            unset($event['npc']);
        //            unset($event['timestamp']);
        //
        //            return $event;
        //        }));

        $firstEngagedAt      = null;
        $totalSpellsAssigned = 0;
        foreach ($npcEngagedAndDiedEvents as $event) {
            /** @var array{type: string, timestamp: Carbon, npc: CombatLogRouteNpcRequestDto} $event */
            $realUiMapId = Floor::UI_MAP_ID_MAPPING[$event['npc']->getCoord()->getUiMapId()] ?? $event['npc']->getCoord()->getUiMapId();
            if ($this->currentFloor === null || $realUiMapId !== $this->currentFloor->ui_map_id) {
                $newFloor = $this->findFloorByUiMapIdInVisitOrder($event['npc']->getCoord()->getUiMapId());

                if ($newFloor === null) {
                    // First floor ever, can't find it? Assign the default floor
                    if ($this->currentFloor === null) {
                        $this->currentFloor = $this->floorRepository->getDefaultFloorForDungeon($this->dungeonRoute->dungeon_id);

                        $this->log->buildKillZonesFloorAssigningDefaultFloor(currentFloorId: $this->currentFloor?->id);
                    }
                } else {
                    $this->currentFloor = $newFloor;
                    $this->log->buildKillZonesNewCurrentFloor(floorId: $this->currentFloor->id, uiMapId: $this->currentFloor->ui_map_id);
                }
            }

            $uniqueUid = $event['npc']->getUniqueId();
            if ($event['type'] === 'engaged') {
                if ($firstEngagedAt === null) {
                    $firstEngagedAt = $event['npc']->getEngagedAt();
                }

                /** @var ActivePull|null $activePull */
                $activePull = $this->activePullCollection->last();

                if ($activePull === null) {
                    $activePull = $this->activePullCollection->addNewPull();
                    $this->log->buildKillZonesCreateNewActivePull();
                } elseif ($activePull->isCompleted()) {
                    $activePull = $this->activePullCollection->addNewPull();
                    $this->log->buildKillZonesCreateNewActivePullChainPullCompleted();
                } // Check if we need to account for chain pulling
                elseif (($activePullAverageHPPercent = $activePull->getAverageHPPercentAt($event['npc']->getEngagedAt()))
                    <= self::CHAIN_PULL_DETECTION_HP_PERCENT) {
                    $activePull = $this->activePullCollection->addNewPull();
                    $this->log->buildKillZonesCreateNewActiveChainPull(activePullAverageHPPercent: $activePullAverageHPPercent, chainPullDetectionHPPercent: self::CHAIN_PULL_DETECTION_HP_PERCENT);
                }

                $activePullEnemy = $this->createActivePullEnemy($event['npc']);
                $closestEnemy    = $this->findUnkilledEnemyForNpcAtIngameLocation(
                    $activePullEnemy,
                    $this->activePullCollection->getInCombatGroups(),
                );
                $resolvedEnemy = $closestEnemy->getEnemy();

                if ($resolvedEnemy === null) {
                    $this->log->buildKillZonesUnableToFindEnemyForNpc(uniqueUid: $uniqueUid);

                    continue;
                }

                // Ensure we know about the enemy being resolved fully
                $event['npc']->setResolvedEnemy($resolvedEnemy)
                    ->setResolvedEnemyDistance($closestEnemy->getDistanceBetweenEnemies());
                $activePullEnemy->setResolvedEnemy($resolvedEnemy);

                $this->followResolvedEnemyToSiblingFloor($resolvedEnemy);

                // A bit of a hack slash exception for Darkflame Cleft. In the second part of the dungeon you cycle back
                // to the beginning, but you're now phased in a Shadow Realm. I split this off in a separate floor so
                // that the enemies are not on the same floor as the original enemies that you already killed.
                // So what we do here is forcibly yoink the originally killed enemy (that you sent me) to the new floor.
                if ($this->dungeonRoute->dungeon->key === DungeonKey::DARKFLAME_CLEFT->value) {
                    $event['npc']->getCoord()->uiMapId = $resolvedEnemy->floor->ui_map_id;
                }

                $this->log->buildKillZonesEnemyEngaged(uniqueUid: $uniqueUid, timestamp: $event['npc']->getEngagedAt()->toDateTimeString());
                $activePull->enemyEngaged($activePullEnemy);
            } elseif ($event['type'] === 'died') {
                // Find the pull that this enemy is part of
                $diedInActivePull = null;
                foreach ($this->activePullCollection as $activePull) {
                    /** @var ActivePull $activePull */
                    if ($activePull->isEnemyInCombat($uniqueUid)) {
                        $this->killEnemyInPull($activePull, $event['npc']->getUniqueId());
                        $diedInActivePull = $activePull;
                        $this->log->buildKillZonesEnemyKilled(uniqueUid: $uniqueUid, timestamp: $event['npc']->getDiedAt()->toDateTimeString());
                    }
                }

                $lastDiedNpc = $event['npc'];

                $awardedNpcIds = $this->notifyRulesEnemyDied($event['npc']->npcId, $event['npc']->getResolvedEnemy());

                // Must happen before the pulls below are created, so the awarded kills are part of the pull that
                // triggered them rather than of one after it
                if ($awardedNpcIds->isNotEmpty()) {
                    $this->awardEnemyKills(
                        $awardedNpcIds,
                        $diedInActivePull,
                        $this->createActivePullEnemy($event['npc']),
                    );
                }

                // Handle spells and the actual creation of pulls
                /** @var ActivePull|null $firstActivePull */
                $firstActivePull          = $this->activePullCollection->first();
                $firstActivePullCompleted = $firstActivePull?->isCompleted() ?? false;
                foreach ($this->activePullCollection as $pullIndex => $activePull) {
                    /** @var ActivePull $activePull */
                    if ($activePull->isCompleted()) {
                        if (!$firstActivePullCompleted) {
                            // Chain pulls are NEVER completed before the original pull! If they ARE, then it wasn't a
                            // chain pull but more like a delayed pull into a big one
                            $firstActivePull?->merge($activePull);
                        } else {
                            $totalSpellsAssigned += $this->assignSpellsCastBetweenToActivePull($activePull, $event['npc']->getDiedAt());

                            $this->createPull($activePull);
                        }

                        $this->activePullCollection->forget($pullIndex);
                    }
                }
            }
        }

        // Every route posted here is of a run that reached its end - challengeMode.end is required on the request
        $this->awardRunFinishedEnemyKills(
            $lastDiedNpc === null ? null : $this->createActivePullEnemy($lastDiedNpc),
        );

        // Handle spells and the actual creation of pulls for all remaining active pulls
        foreach ($this->activePullCollection as $activePull) {
            $this->log->buildKillZonesCreateNewFinalPull(guids: $activePull->getEnemiesKilled()->keys()->toArray());

            $totalSpellsAssigned += $this->assignSpellsCastBetweenToActivePull($activePull);
            $this->createPull($activePull);
        }

        if ($totalSpellsAssigned !== $this->combatLogRoute->getSpells()->count()) {
            $this->log->buildKillZonesNotAllSpellsAssigned(totalAssignedSpells: $totalSpellsAssigned, totalSpells: $this->combatLogRoute->getSpells()->count());
        }
    }

    /**
     * The builder asks on every event whose ui_map_id differs from the current floor's, which is every event when the
     * ui_map_id matches no floor at all, so the candidates are fetched once per ui_map_id.
     */
    private function findFloorByUiMapIdInVisitOrder(int $uiMapId): ?Floor
    {
        $key = sprintf('%d-%d', $this->dungeonRoute->dungeon_id, $uiMapId);

        if (!$this->floorsByDungeonAndUiMapId->has($key)) {
            $this->floorsByDungeonAndUiMapId->put(
                $key,
                $this->floorRepository->findAllByUiMapId($uiMapId, $this->dungeonRoute->dungeon_id),
            );
        }

        return $this->floorRepository->pickFloorInVisitOrder($this->floorsByDungeonAndUiMapId->get($key) ?? collect(), $this->currentFloor);
    }

    /**
     * The logged ui_map_id cannot tell floors that share it apart, but the enemy the npc resolved to can: when it
     * lies on another floor with the current floor's ui_map_id, the party is on that floor instead.
     */
    private function followResolvedEnemyToSiblingFloor(Enemy $resolvedEnemy): void
    {
        $resolvedFloor = $resolvedEnemy->floor;

        if ($this->currentFloor === null ||
            empty($this->currentFloor->ui_map_id) ||
            $resolvedFloor->id === $this->currentFloor->id ||
            $resolvedFloor->ui_map_id !== $this->currentFloor->ui_map_id) {
            return;
        }

        $this->currentFloor = $resolvedFloor;
        $this->log->buildKillZonesNewCurrentFloorFromResolvedEnemy(enemyId: $resolvedEnemy->id, floorId: $resolvedFloor->id, uiMapId: $resolvedFloor->ui_map_id);
    }

    /**
     * @return int Returns the amount of spells assigned to the pull.
     */
    private function assignSpellsCastBetweenToActivePull(ActivePull $activePull, ?Carbon $lastDiedAt = null): int
    {
        $assignedSpells = 0;

        $firstEngagedAt = null;
        foreach ($activePull->getEnemiesKilled() as $killedEnemy) {
            if ($firstEngagedAt === null || $killedEnemy->getEngagedAt()->isBefore($firstEngagedAt)) {
                $firstEngagedAt = $killedEnemy->getEngagedAt();
            }
        }

        // Determine the spells that were cast during this pull
        foreach ($this->combatLogRoute->getSpells() as $spell) {
            if ($lastDiedAt !== null) {
                if ($spell->getCastAt()->between($firstEngagedAt ?? Carbon::now(), $lastDiedAt)) {
                    if (!$this->validSpellsById->has($spell->getSpellId())) {
                        $this->log->determineSpellsCastBetweenInvalidSpellIdBetween(spellId: $spell->getSpellId());

                        continue;
                    }
                    $activePull->addSpell($spell->getSpellId());
                    $assignedSpells++;
                }
            } elseif ($firstEngagedAt !== null && $spell->getCastAt()->isAfter($firstEngagedAt)) {
                if (!$this->validSpellsById->has($spell->getSpellId())) {
                    $this->log->determineSpellsCastBetweenInvalidSpellIdAfter(spellId: $spell->getSpellId());

                    continue;
                }

                $activePull->addSpell($spell->getSpellId());
                $assignedSpells++;
            }
        }

        return $assignedSpells;
    }

    private function createActivePullEnemy(CombatLogRouteNpcRequestDto $npc): ActivePullEnemy
    {
        return new ActivePullEnemy(
            $npc->getUniqueId(),
            $npc->getNpcId(),
            $npc->getCoord()->getX(),
            $npc->getCoord()->getY(),
            $npc->getEngagedAt(),
            $npc->getDiedAt(),
        );
    }
}
