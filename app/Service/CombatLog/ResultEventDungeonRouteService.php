<?php

namespace App\Service\CombatLog;

use App\Logic\Structs\IngameXY;
use App\Models\CombatLog\ChallengeModeRun;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\MapIcon;
use App\Models\MapIconType;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\EnemyRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneEnemyRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneSpellRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Service\CombatLog\Builders\ResultEventDungeonRouteBuilder;
use App\Service\CombatLog\Exceptions\AdvancedLogNotEnabledException;
use App\Service\CombatLog\Exceptions\DungeonNotSupportedException;
use App\Service\CombatLog\Exceptions\NoChallangeModeStartFoundException;
use App\Service\CombatLog\Logging\CombatLogDungeonRouteServiceLoggingInterface;
use App\Service\CombatLog\ResultEvents\BaseResultEvent;
use App\Service\CombatLog\ResultEvents\ChallengeModeEnd as ChallengeModeEndResultEvent;
use App\Service\CombatLog\ResultEvents\ChallengeModeStart as ChallengeModeStartResultEvent;
use App\Service\CombatLog\ResultEvents\MapChange as MapChangeResultEvent;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use RuntimeException;
use Wotuu\WowCombatLog\CombatEvents\AdvancedCombatLogEvent;
use Wotuu\WowCombatLog\Guid\Creature;

class ResultEventDungeonRouteService implements ResultEventDungeonRouteServiceInterface
{
    public function __construct(
        protected CombatLogService                                    $combatLogService,
        protected SeasonServiceInterface                              $seasonService,
        protected CoordinatesServiceInterface                         $coordinatesService,
        protected DungeonRouteRepositoryInterface                     $dungeonRouteRepository,
        protected KillZoneRepositoryInterface                         $killZoneRepository,
        protected KillZoneEnemyRepositoryInterface                    $killZoneEnemyRepository,
        protected KillZoneSpellRepositoryInterface                    $killZoneSpellRepository,
        protected EnemyRepositoryInterface                            $enemyRepository,
        protected NpcRepositoryInterface                              $npcRepository,
        private readonly CombatLogDungeonRouteServiceLoggingInterface $log,
    ) {
    }

    /**
     * @return Collection<int, DungeonRoute>
     *
     * @throws InvalidArgumentException           If combat log does not exist
     * @throws AdvancedLogNotEnabledException
     * @throws DungeonNotSupportedException
     * @throws NoChallangeModeStartFoundException
     * @throws Exception
     */
    public function convertCombatLogToDungeonRoutes(string $combatLogFilePath): Collection
    {
        ini_set('max_execution_time', 1800);

        try {
            $this->log->convertCombatLogToDungeonRoutesStart(combatLogFilePath: $combatLogFilePath);

            $result = collect();

            $dungeonRoute = null;
            $resultEvents = $this->combatLogService->getResultEventsForChallengeMode($combatLogFilePath, $dungeonRoute);
            if (!($dungeonRoute instanceof DungeonRoute)) {
                throw new Exception('Unable to generate dungeon route from combat log!');
            }

            // <editor-fold desc="Debug" defaultstate="collapsed">
            //            dd($resultEvents->map(function (BaseResultEvent $resultEvent) {
            //                if ($resultEvent instanceof MapChangeResultEvent) {
            //                    return sprintf('%s: %s -> %s',
            //                        $resultEvent->getBaseEvent()->getTimestamp()->toDateTimeString(),
            //                        get_class($resultEvent),
            //                        __($resultEvent->getFloor()?->name ??
            //                        sprintf('unknown floor (%s, %d)', $resultEvent->getMapChangeEvent()->getUiMapName(), $resultEvent->getMapChangeEvent()->getUiMapID()))
            //                    );
            //                } else if ($resultEvent instanceof EnemyEngaged) {
            //                    return sprintf('%s: %s -> %s',
            //                        $resultEvent->getBaseEvent()->getTimestamp()->toDateTimeString(),
            //                        get_class($resultEvent),
            //                        $resultEvent->getGuid()->getGuid()
            //                    );
            //                } else if ($resultEvent instanceof EnemyKilled) {
            //                    $baseEvent = $resultEvent->getBaseEvent();
            //                    if ($baseEvent instanceof GenericSpecialEvent || $baseEvent instanceof CombatLogEvent) {
            //                        $genericData = $baseEvent->getGenericData();
            //                    } else {
            //                        return 'EVENT HAS NO GENERIC DATA';
            //                    }
            //
            //                    return sprintf('%s: %s -> %s',
            //                        $resultEvent->getBaseEvent()->getTimestamp()->toDateTimeString(),
            //                        get_class($resultEvent),
            //                        $genericData->getDestGuid()->getGuid()
            //                    );
            //                } else {
            //                    return get_class($resultEvent);
            //                }
            //            }));
            // </editor-fold>

            $this->saveChallengeModeRun($resultEvents, $dungeonRoute);

            $dungeonRoute = new ResultEventDungeonRouteBuilder(
                $this->coordinatesService,
                $this->dungeonRouteRepository,
                $this->killZoneRepository,
                $this->killZoneEnemyRepository,
                $this->killZoneSpellRepository,
                $this->enemyRepository,
                $this->npcRepository,
                $dungeonRoute,
                $resultEvents,
            )->build();

            if (config('app.debug')) {
                $this->generateMapIconsFromEvents(
                    $dungeonRoute->getMappingVersionOrFail(),
                    $resultEvents,
                    $dungeonRoute,
                );
            }

            $result->push($dungeonRoute);
        } finally {
            $this->log->convertCombatLogToDungeonRoutesEnd();
        }

        return $result;
    }

    /**
     * @param Collection<int, BaseResultEvent> $resultEvents
     */
    private function saveChallengeModeRun(Collection $resultEvents, DungeonRoute $dungeonRoute): void
    {
        $now                = Carbon::now()->toDateTimeString();
        $challengeModeStart = null;
        $challengeModeEnd   = null;

        foreach ($resultEvents as $resultEvent) {
            if ($resultEvent instanceof ChallengeModeStartResultEvent) {
                $challengeModeStart = $resultEvent;
            } elseif ($resultEvent instanceof ChallengeModeEndResultEvent) {
                $challengeModeEnd = $resultEvent;
            }
        }

        if ($challengeModeStart === null || $challengeModeEnd === null) {
            throw new RuntimeException('Result events are missing the challenge mode start or end event');
        }

        ChallengeModeRun::create([
            'dungeon_id'       => $dungeonRoute->dungeon_id,
            'dungeon_route_id' => $dungeonRoute->id,
            'level'            => $challengeModeStart->getChallengeModeStartEvent()->getKeystoneLevel(),
            'success'          => $challengeModeEnd->getChallengeModeEndEvent()->getSuccess(),
            'total_time_ms'    => $challengeModeEnd->getChallengeModeEndEvent()->getTotalTimeMS(),
            'created_at'       => $now,
        ]);
    }

    /**
     * @param Collection<int, BaseResultEvent> $resultEvents
     */
    private function generateMapIconsFromEvents(
        MappingVersion $mappingVersion,
        Collection     $resultEvents,
        ?DungeonRoute  $dungeonRoute = null,
    ): void {
        $currentFloor      = null;
        $mapIconAttributes = collect();
        foreach ($resultEvents as $resultEvent) {
            if ($resultEvent instanceof MapChangeResultEvent) {
                $currentFloor = $resultEvent->getFloorInDungeon($mappingVersion->dungeon_id) ?? $currentFloor;

                continue;
            } elseif ($currentFloor === null) {
                continue;
            } elseif ($resultEvent instanceof ChallengeModeEndResultEvent) {
                break;
            } elseif (!($resultEvent->getBaseEvent() instanceof AdvancedCombatLogEvent)) {
                // Non-advanced combat logs don't have the info we need
                continue;
            }

            /** @var AdvancedCombatLogEvent $combatLogEvent */
            $combatLogEvent = $resultEvent->getBaseEvent();

            $latLng = $this->coordinatesService->calculateMapLocationForIngameLocation(
                new IngameXY(
                    $combatLogEvent->getAdvancedData()->getPositionX(),
                    $combatLogEvent->getAdvancedData()->getPositionY(),
                    $currentFloor,
                ),
            );

            $comment    = '';
            $sourceGuid = $combatLogEvent->getGenericData()->getSourceGuid();
            $destGuid   = $combatLogEvent->getGenericData()->getDestGuid();
            if ($sourceGuid instanceof Creature && $sourceGuid->getUnitType() !== Creature::CREATURE_UNIT_TYPE_PET) {
                $comment = sprintf(
                    '%s: source (%s): %s -> %s @ %s,%s',
                    $combatLogEvent->getTimestamp()->toDateTimeString('millisecond'),
                    $sourceGuid->getUnitType(),
                    $sourceGuid->getGuid(),
                    $combatLogEvent->getGenericData()->getSourceName(),
                    $combatLogEvent->getAdvancedData()->getPositionX(),
                    $combatLogEvent->getAdvancedData()->getPositionY(),
                );
            } elseif ($destGuid instanceof Creature) {
                $comment = sprintf(
                    '%s: dest (%s): %s -> %s @ %s,%s',
                    $combatLogEvent->getTimestamp()->toDateTimeString('millisecond'),
                    $destGuid->getUnitType(),
                    $destGuid->getGuid(),
                    $combatLogEvent->getGenericData()->getDestName(),
                    $combatLogEvent->getAdvancedData()->getPositionX(),
                    $combatLogEvent->getAdvancedData()->getPositionY(),
                );
            }

            $mapIconAttributes->push(array_merge([
                'mapping_version_id' => $mappingVersion->id,
                'floor_id'           => $currentFloor->id,
                'dungeon_route_id'   => $dungeonRoute?->id ?? null, // @phpstan-ignore nullsafe.neverNull
                'team_id'            => null,
                'map_icon_type_id'   => MapIconType::ALL[MapIconType::MAP_ICON_TYPE_DOT_YELLOW],
                'comment'            => $comment,
                'permanent_tooltip'  => 0,
            ], $latLng->toArray()));
        }

        MapIcon::insert($mapIconAttributes->toArray());
    }
}
