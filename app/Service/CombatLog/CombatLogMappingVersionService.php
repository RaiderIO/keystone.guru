<?php

namespace App\Service\CombatLog;

use App\Logic\Structs\IngameXY;
use App\Logic\Structs\LatLng;
use App\Models\Dungeon;
use App\Models\EnemyPatrol;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcType;
use App\Repositories\Interfaces\EnemyPatrolRepositoryInterface;
use App\Repositories\Interfaces\EnemyRepositoryInterface;
use App\Repositories\Interfaces\Floor\FloorRepositoryInterface;
use App\Repositories\Interfaces\Mapping\MappingVersionRepositoryInterface;
use App\Repositories\Interfaces\PolylineRepositoryInterface;
use App\Service\CombatLog\Dtos\ChallengeMode;
use App\Service\CombatLog\Exceptions\CombatLogParseException;
use App\Service\CombatLog\Exceptions\DungeonHasNoNpcsException;
use App\Service\CombatLog\Exceptions\DungeonNotSupportedException;
use App\Service\CombatLog\Logging\CombatLogMappingVersionServiceLoggingInterface;
use App\Service\Coordinates\CoordinatesService;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use RedisException;
use Throwable;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatEvents\AdvancedCombatLogEvent;
use Wotuu\WowCombatLog\CombatLogEntry;
use Wotuu\WowCombatLog\Guid\Creature;
use Wotuu\WowCombatLog\SpecialEvents\ChallengeModeStart;
use Wotuu\WowCombatLog\SpecialEvents\MapChange;
use Wotuu\WowCombatLog\SpecialEvents\SpecialEvent;
use Wotuu\WowCombatLog\SpecialEvents\ZoneChange;

class CombatLogMappingVersionService implements CombatLogMappingVersionServiceInterface
{
    public function __construct(
        private readonly CombatLogServiceInterface                      $combatLogService,
        private readonly CoordinatesServiceInterface                    $coordinatesService,
        private readonly FloorRepositoryInterface                       $floorRepository,
        private readonly MappingVersionRepositoryInterface              $mappingVersionRepository,
        private readonly EnemyRepositoryInterface                       $enemyRepository,
        private readonly EnemyPatrolRepositoryInterface                 $enemyPatrolRepository,
        private readonly PolylineRepositoryInterface                    $polylineRepository,
        private readonly CombatLogMappingVersionServiceLoggingInterface $log,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function createMappingVersionFromChallengeMode(
        string      $filePath,
        GameVersion $gameVersion,
    ): ?MappingVersion {
        $this->log->createMappingVersionFromChallengeModeStart(filePath: $filePath);

        try {
            /** @var Collection<int, ChallengeMode> $challengeModes */
            $challengeModes = collect();

            $mappingVersion = $this->createMappingVersionFromCombatLog($filePath, static function (
                BaseEvent $parsedEvent,
            ) {
                $dungeon = null;
                // Ensure we know the dungeon and verify it
                if ($parsedEvent instanceof ChallengeModeStart) {
                    $dungeon = Dungeon::where('challenge_mode_id', $parsedEvent->getChallengeModeID())->firstOrFail();
                }

                return $dungeon;
            }, $gameVersion, challengeModes: $challengeModes);

            // Only a log holding exactly one run maps onto a single dungeon
            if ($challengeModes->count() <= 0) {
                $this->log->createMappingVersionFromChallengeModeNoChallengeModesFound();
            } elseif ($challengeModes->count() > 1) {
                $this->log->createMappingVersionFromChallengeModeMultipleChallengeModesFound(challengeModeCount: $challengeModes->count());
            }
        } finally {
            $this->log->createMappingVersionFromChallengeModeEnd();
        }

        return $mappingVersion;
    }

    public function createMappingVersionFromDungeonOrRaid(
        string          $filePath,
        GameVersion     $gameVersion,
        ?MappingVersion $mappingVersion = null,
        bool            $enemyConnections = false,
    ): ?MappingVersion {
        $this->log->createMappingVersionFromDungeonOrRaidStart($filePath);

        try {
            $mappingVersion = $this->createMappingVersionFromCombatLog($filePath, static function (
                BaseEvent $parsedEvent,
            ) {
                $dungeon = null;
                // Ensure we know the dungeon and verify it
                if ($parsedEvent instanceof ZoneChange) {
                    $dungeon = Dungeon::where('map_id', $parsedEvent->getZoneId())->firstOrFail();
                }

                return $dungeon;
            }, $gameVersion, $mappingVersion, $enemyConnections);
        } finally {
            $this->log->createMappingVersionFromDungeonOrRaidEnd();
        }

        return $mappingVersion;
    }

    /**
     * @param Collection<int, ChallengeMode>|null $challengeModes When set, receives every challenge mode in the log, and
     *                                                            the mapping version is only kept when there is exactly one
     */
    private function createMappingVersionFromCombatLog(
        string          $filePath,
        callable        $extractDungeonCallable,
        GameVersion     $gameVersion,
        ?MappingVersion $mappingVersion = null,
        bool            $enemyConnections = false,
        ?Collection     $challengeModes = null,
    ): ?MappingVersion {
        $hasExistingMappingVersion = $mappingVersion !== null;

        $now = Carbon::now();
        $mappingVersion ??= $this->mappingVersionRepository->create([
            'dungeon_id'      => -1,
            'game_version_id' => $gameVersion->id,
            'version'         => 1,
            // Derived from a combat log, not from MDT - and it is attached to a real dungeon further down
            // once the log reveals which one, so it must never become an MDT string's import target (#4280).
            'mdt_changes_pending'   => true,
            'enemy_forces_required' => 0,
            'timer_max_seconds'     => 0,
            'updated_at'            => $now,
            'created_at'            => $now,
        ]);

        /** @var Dungeon|null $dungeon */
        $dungeon = null;
        /** @var Floor|null $currentFloor */
        $currentFloor = null;
        /** @var Collection<int, Npc> $npcs */
        $npcs = collect();

        $enemiesAttributes          = [];
        $enemyConnectionsAttributes = [];
        /** @var LatLng|null $previousEnemyLatLng */
        $previousEnemyLatLng = null;

        $parseCombatLogCallback = function (
            int    $combatLogVersion,
            bool   $advancedLoggingEnabled,
            string $rawEvent,
            int    $lineNr,
        ) use (
            $filePath,
            $extractDungeonCallable,
            $challengeModes,
            $hasExistingMappingVersion,
            &$mappingVersion,
            &$dungeon,
            &$currentFloor,
            &$npcs,
            &$enemiesAttributes,
            &$enemyConnectionsAttributes,
            &$previousEnemyLatLng
        ) {
            $this->log->addContext('lineNr', [
                'combatLogVersion' => $combatLogVersion,
                'rawEvent'         => trim($rawEvent),
                'lineNr'           => $lineNr,
            ]);

            $combatLogEntry = (new CombatLogEntry($rawEvent));
            $parsedEvent    = $combatLogEntry->parseEvent([], $combatLogVersion);

            if ($challengeModes !== null && $parsedEvent instanceof ChallengeModeStart) {
                $challengeModes->push($this->combatLogService->createChallengeMode($parsedEvent));
            }

            if ($combatLogEntry->getParsedTimestamp() === null) {
                $this->log->createMappingVersionFromCombatLogTimestampNotSet();

                return $parsedEvent;
            }

            // One way or another, enforce we extract the dungeon from the combat log
            if ($dungeon === null) {
                if (($dungeon = $extractDungeonCallable($parsedEvent)) === null) {
                    $this->log->createMappingVersionFromCombatLogSkipEntryNoDungeon();
                } else {
                    if ($hasExistingMappingVersion) {
                        $dungeon = $mappingVersion->dungeon;
                        $this->log->createMappingVersionFromCombatLogDungeonFromExistingMappingVersion(dungeonId: $dungeon->id);
                    } else {
                        foreach ($dungeon->floors as $floor) {
                            if ($floor->ingame_min_x === null || $floor->ingame_min_y === null || $floor->ingame_max_x === null || $floor->ingame_max_y === null) {
                                throw new Exception(
                                    sprintf('Floor %s is not configured yet - cannot place enemies on it!', __($floor->name, [], 'en_US')),
                                );
                            }
                        }

                        // We expect it to be 1 since we just created a mapping version
                        //                    if ($dungeon->mappingVersions()->count() > 1) {
                        //                        $mappingVersion->delete();
                        //
                        //                        throw new Exception('Unable to create initial mapping version from combat log - there are already mapping versions for this dungeon!');
                        //                    }

                        // If the dungeon was found, update the mapping version - scoped by game_version_id,
                        // since `version` is only unique per game version (see #3720)
                        $mostRecentMappingVersion = $this->mappingVersionRepository->findNewestInGameVersion($dungeon->id, $mappingVersion->game_version_id);

                        $newMappingVersionVersion = $mostRecentMappingVersion === null ? 1 : $mostRecentMappingVersion->version + 1;

                        $mappingVersion->update([
                            'dungeon_id' => $dungeon->id,
                            'version'    => $newMappingVersionVersion,
                        ]);
                        $mappingVersion->setRelation('dungeon', $dungeon);
                    }

                    $dungeon->load('npcs');
                    $npcs = $dungeon->npcs->keyBy('id');

                    // Every creature in the combat log is matched against this list further down. With no NPCs
                    // attached to the dungeon each and every one of them is skipped, and the import quietly
                    // yields a mapping version with zero enemies - fail loudly instead (#4354).
                    if ($npcs->isEmpty()) {
                        throw new DungeonHasNoNpcsException(
                            sprintf(
                                'Dungeon %s has no NPCs attached to it - every enemy in the combat log would be skipped. Run `php artisan combatlog:extractdata %s` first to create the dungeon\'s NPCs from this combat log.',
                                __($dungeon->name, [], 'en_US'),
                                $filePath,
                            ),
                        );
                    }

                    // Assign the default floor in case there's no MapChange event coming (Ara-Kara is one such?)
                    /** @var Floor $currentFloor */
                    $currentFloor = $dungeon->floors()->firstWhere('default', true);
                    $this->log->createMappingVersionFromCombatLogCurrentFloorDefaultFloor(dungeonId: $dungeon->id, defaultFloorId: $currentFloor->id);
                }

                return $parsedEvent;
            }

            // Ensure we know the floor
            if ($parsedEvent instanceof MapChange) {
                $currentFloor = $this->floorRepository->findByUiMapId($parsedEvent->getUiMapID(), $dungeon->id);
                if ($currentFloor === null) {
                    $this->log->createMappingVersionFromCombatLogSkipEntryMapChangeFloorNotFound(uiMapId: $parsedEvent->getUiMapID(), dungeonId: $dungeon->id);

                    return $parsedEvent;
                }

                $this->log->createMappingVersionFromCombatLogCurrentFloorFromMapChange(uiMapId: $parsedEvent->getUiMapID(), id: $currentFloor->id);
            } elseif ($currentFloor === null) {
                $this->log->createMappingVersionFromCombatLogSkipEntryNoFloor();

                return $parsedEvent;
            }

            if ($parsedEvent instanceof AdvancedCombatLogEvent) {
                $guid = $parsedEvent->getAdvancedData()->getInfoGuid();

                if ($guid instanceof Creature) {
                    if (!$npcs->has($guid->getId())) {
                        $this->log->createMappingVersionFromCombatLogUnableToFindNpc(floorId: $currentFloor->id, npcId: $guid->getId());

                        return $parsedEvent;
                    }

                    /** @var Npc $npc */
                    $npc = $npcs->get($guid->getId());
                    if ($npc->npc_type_id === NpcType::CRITTER) {
                        $this->log->createMappingVersionFromCombatLogSkipEnemyIsCritter(floorId: $currentFloor->id, npcId: $guid->getId());

                        return $parsedEvent;
                    }

                    $latLng = $this->coordinatesService->calculateMapLocationForIngameLocation(
                        new IngameXY(
                            $parsedEvent->getAdvancedData()->getPositionX(),
                            $parsedEvent->getAdvancedData()->getPositionY(),
                            $currentFloor,
                        ),
                    );

                    $enemiesAttributes[] = array_merge([
                        'floor_id'           => $currentFloor->id,
                        'mapping_version_id' => $mappingVersion->id,
                        'npc_id'             => $guid->getId(),
                        'required'           => 0,
                        'skippable'          => 0,
                    ], $latLng->toArray());

                    $enemyConnectionsAttributes[] = [
                        'mapping_version_id' => $mappingVersion->id,
                        'floor_id'           => $currentFloor->id,
                        'polyline'           => [
                            'model_id'    => -1,
                            'model_class' => EnemyPatrol::class,
                            'lat_lngs'    => [
                                [
                                    'lat' => $previousEnemyLatLng?->getLat() ?? CoordinatesService::MAP_MAX_LAT,
                                    'lng' => $previousEnemyLatLng?->getLng() ?? CoordinatesService::MAP_MAX_LNG,
                                ],
                                [
                                    'lat' => $latLng->getLat(),
                                    'lng' => $latLng->getLng(),
                                ],
                            ],
                        ],
                    ];

                    $previousEnemyLatLng = $latLng;

                    $this->log->createMappingVersionFromCombatLogNewEnemy(floorId: $currentFloor->id, npcId: $guid->getId());
                }
            }

            return $parsedEvent;
        };

        /** @var CombatLogParseException|null $deferredParseException */
        $deferredParseException = null;
        if ($challengeModes !== null) {
            // A dungeon that cannot be mapped only matters once the log turns out to hold exactly one run, so keep
            // reading to count the runs, collecting only challenge modes after the first failure
            $parseCombatLogCallback = function (
                int    $combatLogVersion,
                bool   $advancedLoggingEnabled,
                string $rawEvent,
                int    $lineNr,
            ) use ($parseCombatLogCallback, $challengeModes, &$deferredParseException): ?BaseEvent {
                if ($deferredParseException === null) {
                    try {
                        return $parseCombatLogCallback($combatLogVersion, $advancedLoggingEnabled, $rawEvent, $lineNr);
                    } catch (DungeonNotSupportedException|RedisException $exception) {
                        throw $exception;
                    } catch (Exception $exception) {
                        $deferredParseException = new CombatLogParseException($lineNr, trim($rawEvent), $exception->getMessage(), $exception);

                        return null;
                    }
                }

                $parsedEvent = new CombatLogEntry($rawEvent)->parseEvent([
                    SpecialEvent::SPECIAL_EVENT_COMBAT_LOG_VERSION,
                    SpecialEvent::SPECIAL_EVENT_CHALLENGE_MODE_START,
                ], $combatLogVersion);

                if ($parsedEvent instanceof ChallengeModeStart) {
                    $challengeModes->push($this->combatLogService->createChallengeMode($parsedEvent));
                }

                return $parsedEvent;
            };
        }

        try {
            $this->combatLogService->parseCombatLog($filePath, $parseCombatLogCallback);

            if ($challengeModes !== null && $challengeModes->count() !== 1) {
                if (!$hasExistingMappingVersion) {
                    $mappingVersion->delete();
                }

                $this->log->removeContext('lineNr');

                return null;
            }

            if ($deferredParseException !== null) {
                throw $deferredParseException;
            }
        } catch (Throwable $throwable) {
            // The mapping version is created up-front, before the log reveals which dungeon it belongs to.
            // None of the cleanup below runs when the parse throws, so drop it here instead of leaving an
            // empty mapping version behind for every failed attempt (#4354).
            if (!$hasExistingMappingVersion) {
                $mappingVersion->delete();
            }

            // parseCombatLog() reports anything its callback throws as a parse failure. Unwrap our own
            // exception so the caller sees the actual problem instead of "unable to parse line N".
            $previousThrowable = $throwable->getPrevious();
            if ($throwable instanceof CombatLogParseException && $previousThrowable instanceof DungeonHasNoNpcsException) {
                throw $previousThrowable;
            }

            throw $throwable;
        }

        if ($enemiesAttributes !== []) {
            $this->enemyRepository->insert($enemiesAttributes);
        }

        // Without enemies there is nothing to connect, and the $weightStep below would divide by zero
        if ($enemyConnections && count($enemiesAttributes) > 1) {
            $enemyConnectionsGradient = [
                [
                    0,
                    '#00FF00',
                ],
                [
                    50,
                    '#0000BB',
                ],
                [
                    100,
                    '#FF0000',
                ],
            ];

            $weightStep = 100 / count($enemiesAttributes);

            // Save all polylines
            $currentWeight = 0;
            $polyLines     = [];
            foreach ($enemyConnectionsAttributes as $enemyConnectionAttributes) {
                $polyLineAttributes = array_merge($enemyConnectionAttributes['polyline'], [
                    'color'         => pickHexFromHandlers($enemyConnectionsGradient, $currentWeight += $weightStep),
                    'vertices_json' => json_encode($enemyConnectionAttributes['polyline']['lat_lngs']),
                ]);

                unset($polyLineAttributes['lat_lngs']);
                $polyLines[] = $this->polylineRepository->create($polyLineAttributes);
            }

            // Save all paths (as enemy patrols, so I can see them in the mapping version admin) and couple the polylines to them
            $i = 0;
            foreach ($enemyConnectionsAttributes as $enemyConnectionsAttribute) {
                $polyline                                 = $polyLines[$i];
                $enemyConnectionsAttribute['polyline_id'] = $polyline->id;

                $enemyPatrol = $this->enemyPatrolRepository->create($enemyConnectionsAttribute);

                $polyline->update([
                    'model_id' => $enemyPatrol->id,
                ]);

                $i++;
            }
        }

        // Remove the lineNr context since we stopped parsing lines, don't let the last line linger in the context
        $this->log->removeContext('lineNr');

        if ($dungeon === null) {
            $mappingVersion->delete();
        }

        return $mappingVersion;
    }
}
