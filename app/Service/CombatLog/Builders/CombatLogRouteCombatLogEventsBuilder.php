<?php

namespace App\Service\CombatLog\Builders;

use App;
use App\Dto\Request\CombatLog\Route\CombatLogRouteRequestDto;
use App\Models\CombatLog\CombatLogEvent;
use App\Models\CombatLog\CombatLogEventEventType;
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
use App\Service\CombatLog\Builders\Logging\CombatLogRouteCombatLogEventsBuilderLoggingInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * This class generates combat log events that we can insert in the combat log database, then to Opensearch,
 * which is then used for the local Service to have heat map data locally.
 *
 * @author Wouter
 *
 * @since 24/06/2023
 */
class CombatLogRouteCombatLogEventsBuilder extends CombatLogRouteCorrectionBuilder
{
    private readonly CombatLogRouteCombatLogEventsBuilderLoggingInterface $log;

    public function __construct(
        SeasonServiceInterface                    $seasonService,
        SeasonAffixGroupServiceInterface          $seasonAffixGroupService,
        CoordinatesServiceInterface               $coordinatesService,
        DungeonRouteRepositoryInterface           $dungeonRouteRepository,
        DungeonRouteAffixGroupRepositoryInterface $dungeonRouteAffixGroupRepository,
        KillZoneRepositoryInterface               $killZoneRepository,
        KillZoneEnemyRepositoryInterface          $killZoneEnemyRepository,
        KillZoneSpellRepositoryInterface          $killZoneSpellRepository,
        EnemyRepositoryInterface                  $enemyRepository,
        NpcRepositoryInterface                    $npcRepository,
        SpellRepositoryInterface                  $spellRepository,
        FloorRepositoryInterface                  $floorRepository,
        DungeonRepositoryInterface                $dungeonRepository,
        CombatLogRouteRequestDto                  $combatLogRoute,
    ) {
        /** @var CombatLogRouteCombatLogEventsBuilderLoggingInterface $log */
        $log       = App::make(CombatLogRouteCombatLogEventsBuilderLoggingInterface::class);
        $this->log = $log;

        parent::__construct(
            $seasonService,
            $seasonAffixGroupService,
            $coordinatesService,
            $dungeonRouteRepository,
            $dungeonRouteAffixGroupRepository,
            $killZoneRepository,
            $killZoneEnemyRepository,
            $killZoneSpellRepository,
            $enemyRepository,
            $npcRepository,
            $spellRepository,
            $floorRepository,
            $dungeonRepository,
            $combatLogRoute,
        );
    }

    /**
     * @return Collection<int, CombatLogEvent>
     */
    public function getCombatLogEvents(): Collection
    {
        $result = collect();

        try {
            $this->log->getCombatLogEventsStart(runId: $this->combatLogRoute->getMetadata()->runId);

            $correctedCombatLogRoute = $this->getCombatLogRoute();

            $now   = Carbon::now();
            $start = $correctedCombatLogRoute->getChallengeMode()->getStartCarbon();
            $end   = $correctedCombatLogRoute->getChallengeMode()->getEndCarbon();

            foreach ($correctedCombatLogRoute->npcs as $npc) {
                $result->push(new CombatLogEvent(array_merge(
                    $this->getBaseCombatLogEventAttributes($correctedCombatLogRoute, $now, $start, $end, $npc->getCoord()->getUiMapId()),
                    [
                        // Original event location
                        'pos_x'      => round($npc->getCoord()->getX(), 2),
                        'pos_y'      => round($npc->getCoord()->getY(), 2),
                        'pos_grid_x' => $npc->getGridCoord()->x,
                        'pos_grid_y' => $npc->getGridCoord()->y,
                        'event_type' => CombatLogEventEventType::NpcDeath->value,
                        'context'    => json_encode([
                            '@timestamp' => $npc->getDiedAt(),
                            // Resolved enemy location
                            'pos_enemy_x'      => $npc->getCoordEnemy()->x,
                            'pos_enemy_y'      => $npc->getCoordEnemy()->y,
                            'pos_enemy_grid_x' => $npc->getGridCoordEnemy()->x,
                            'pos_enemy_grid_y' => $npc->getGridCoordEnemy()->y,
                        ]),
                    ],
                )));
            }

            foreach ($correctedCombatLogRoute->spells as $spell) {
                $result->push(new CombatLogEvent(array_merge(
                    $this->getBaseCombatLogEventAttributes($correctedCombatLogRoute, $now, $start, $end, $spell->getCoord()->getUiMapId()),
                    [
                        // Original event location
                        'pos_x'      => round($spell->getCoord()->getX(), 2),
                        'pos_y'      => round($spell->getCoord()->getY(), 2),
                        'pos_grid_x' => $spell->getGridCoord()->x,
                        'pos_grid_y' => $spell->getGridCoord()->y,
                        'event_type' => CombatLogEventEventType::PlayerSpell->value,
                        'context'    => json_encode([
                            '@timestamp' => $spell->getCastAt(),
                            'spell_id'   => $spell->spellId,
                        ]),
                    ],
                )));
            }

            foreach ($correctedCombatLogRoute->playerDeaths ?? [] as $playerDeath) { // @phpstan-ignore nullCoalesce.property
                $result->push(new CombatLogEvent(array_merge(
                    $this->getBaseCombatLogEventAttributes($correctedCombatLogRoute, $now, $start, $end, $playerDeath->getCoord()->getUiMapId()),
                    [
                        // Original event location
                        'pos_x'      => round($playerDeath->getCoord()->getX(), 2),
                        'pos_y'      => round($playerDeath->getCoord()->getY(), 2),
                        'pos_grid_x' => $playerDeath->getGridCoord()->x,
                        'pos_grid_y' => $playerDeath->getGridCoord()->y,
                        'event_type' => CombatLogEventEventType::PlayerDeath->value,
                        'context'    => json_encode([
                            '@timestamp'   => $playerDeath->getDiedAt(),
                            'character_id' => $playerDeath->characterId,
                            'class_id'     => $playerDeath->classId,
                            'spec_id'      => $playerDeath->specId,
                            'item_level'   => $playerDeath->itemLevel,
                        ]),
                    ],
                )));
            }
        } finally {
            $this->log->getCombatLogEventsEnd();
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function getBaseCombatLogEventAttributes(
        CombatLogRouteRequestDto $correctedCombatLogRoute,
        Carbon                   $now,
        Carbon                   $start,
        Carbon                   $end,
        int                      $uiMapId,
    ): array {
        // The metadata and challenge mode fields defaulted here are still optional in the combat log route request
        return [
            'run_id'             => $correctedCombatLogRoute->getMetadata()->runId,
            'keystone_run_id'    => $correctedCombatLogRoute->getMetadata()->keystoneRunId,
            'logged_run_id'      => $correctedCombatLogRoute->getMetadata()->loggedRunId,
            'period'             => $correctedCombatLogRoute->getMetadata()->period ?? 0,
            'season'             => $correctedCombatLogRoute->getMetadata()->season ?? '',
            'region_id'          => $correctedCombatLogRoute->getMetadata()->regionId,
            'realm_type'         => $correctedCombatLogRoute->getMetadata()->realmType ?? '',
            'wow_instance_id'    => $correctedCombatLogRoute->getMetadata()->wowInstanceId,
            'challenge_mode_id'  => $correctedCombatLogRoute->getChallengeMode()->challengeModeId,
            'level'              => $correctedCombatLogRoute->getChallengeMode()->level,
            'affix_ids'          => json_encode($correctedCombatLogRoute->getChallengeMode()->affixes),
            'success'            => $correctedCombatLogRoute->getChallengeMode()->success,
            'start'              => $start,
            'end'                => $end,
            'duration_ms'        => $correctedCombatLogRoute->getChallengeMode()->durationMs,
            'par_time_ms'        => $correctedCombatLogRoute->getChallengeMode()->parTimeMs ?? 0,
            'timer_fraction'     => $correctedCombatLogRoute->getChallengeMode()->timerFraction ?? 0,
            'num_deaths'         => $correctedCombatLogRoute->getChallengeMode()->numDeaths ?? 0,
            'ui_map_id'          => $uiMapId,
            'num_members'        => $correctedCombatLogRoute->roster?->numMembers ?? 0, // @phpstan-ignore nullsafe.neverNull
            'average_item_level' => $correctedCombatLogRoute->roster?->averageItemLevel ?? 0, // @phpstan-ignore nullsafe.neverNull
            'characters'         => $this->getCharactersJsonFromRoster($correctedCombatLogRoute),
            'context'            => "[]",
            'created_at'         => $now,
            'updated_at'         => $now,
        ];
    }

    private function getCharactersJsonFromRoster(
        CombatLogRouteRequestDto $correctedCombatLogRoute,
    ): string {
        $result = [];

        for ($i = 0; $i < ($correctedCombatLogRoute->roster?->numMembers ?? 0); $i++) { // @phpstan-ignore nullsafe.neverNull
            $result[] = [
                'id'    => $correctedCombatLogRoute->roster->characterIds[$i] ?? 12345,
                'class' => $correctedCombatLogRoute->roster->classIds[$i] ?? 1,
                // Warrior
                'spec' => $correctedCombatLogRoute->roster->specIds[$i] ?? 73,
                // Warrior Protection
            ];
        }

        return json_encode($result, JSON_THROW_ON_ERROR);
    }
}
