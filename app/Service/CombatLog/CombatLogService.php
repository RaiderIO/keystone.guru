<?php

namespace App\Service\CombatLog;

use App\Logic\Structs\MapBounds;
use App\Logic\Utils\Utf8;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Service\CombatLog\Dtos\ChallengeMode;
use App\Service\CombatLog\Exceptions\AdvancedLogNotEnabledException;
use App\Service\CombatLog\Exceptions\CombatLogParseException;
use App\Service\CombatLog\Exceptions\DungeonNotSupportedException;
use App\Service\CombatLog\Filters\DungeonRoute\CombatLogDungeonRouteFilter;
use App\Service\CombatLog\Filters\DungeonRoute\DungeonRouteFilter;
use App\Service\CombatLog\Filters\MappingVersion\CombatLogDungeonOrRaidFilter;
use App\Service\CombatLog\Logging\CombatLogServiceLoggingInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Exception;
use File;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RedisException;
use Throwable;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatEvents\AdvancedCombatLogEvent;
use Wotuu\WowCombatLog\CombatLogEntry;
use Wotuu\WowCombatLog\CombatLogVersion;
use Wotuu\WowCombatLog\SpecialEvents\ChallengeModeStart as ChallengeModeStartEvent;
use Wotuu\WowCombatLog\SpecialEvents\Interfaces\HasCombatLogVersionInterface;
use Wotuu\WowCombatLog\SpecialEvents\MapChange as MapChangeEvent;
use Wotuu\WowCombatLog\SpecialEvents\SpecialEvent;
use Wotuu\WowCombatLog\SpecialEvents\ZoneChange;
use ZipArchive;

readonly class CombatLogService implements CombatLogServiceInterface
{
    public function __construct(
        private SeasonServiceInterface           $seasonService,
        private SeasonAffixGroupServiceInterface $seasonAffixGroupService,
        private NpcRepositoryInterface           $npcRepository,
        private DungeonRepositoryInterface       $dungeonRepository,
        private CombatLogServiceLoggingInterface $log,
    ) {
    }

    /**
     * @return Collection<int, BaseEvent>
     *
     * @throws Exception
     */
    public function parseCombatLogToEvents(string $filePath): Collection
    {
        $events = new Collection();

        $this->parseCombatLog($filePath, function (
            int    $combatLogVersion,
            bool   $advancedLoggingEnabled,
            string $rawEvent,
        ) use ($events) {
            $parsedEvent = new CombatLogEntry($rawEvent)->parseEvent([], $combatLogVersion);

            if ($parsedEvent !== null) {
                $events->push($parsedEvent);
            } else {
                $this->log->parseCombatLogToEventsUnableToParseRawEvent(rawEvent: trim($rawEvent));
            }

            return $parsedEvent;
        });

        return $events;
    }

    /**
     * {@inheritDoc}
     *
     * @throws Exception
     */
    public function parseCombatLogStreaming(string $filePath, callable $callable, ?callable $onUnparsableLine = null): void
    {
        $this->parseCombatLog($filePath, function (
            int    $combatLogVersion,
            bool   $advancedLoggingEnabled,
            string $rawEvent,
            int    $lineNr,
        ) use ($callable, $onUnparsableLine) {
            try {
                $parsedEvent = new CombatLogEntry($rawEvent)->parseEvent([], $combatLogVersion);
            } catch (Throwable $throwable) {
                if ($onUnparsableLine === null) {
                    throw $throwable;
                }

                $onUnparsableLine(trim($rawEvent), $lineNr, $throwable);

                return null;
            }

            if ($parsedEvent !== null) {
                $callable($parsedEvent, $lineNr);
            } else {
                $this->log->parseCombatLogToEventsUnableToParseRawEvent(rawEvent: trim($rawEvent));
            }

            return $parsedEvent;
        });
    }

    /**
     * @return Collection<int, ChallengeMode>
     *
     * @throws Exception
     */
    public function getChallengeModes(string $filePath): Collection
    {
        $events = new Collection();

        $this->parseCombatLog($filePath, function (
            int    $combatLogVersion,
            bool   $advancedLoggingEnabled,
            string $rawEvent,
        ) use ($events) {
            $parsedEvent = new CombatLogEntry($rawEvent)->parseEvent(
                [SpecialEvent::SPECIAL_EVENT_CHALLENGE_MODE_START],
                $combatLogVersion,
            );
            if ($parsedEvent instanceof ChallengeModeStartEvent) {
                $events->push($this->createChallengeMode($parsedEvent));
            }

            return $parsedEvent;
        });

        return $events;
    }

    /**
     * @throws DungeonNotSupportedException
     */
    public function createChallengeMode(ChallengeModeStartEvent $challengeModeStartEvent): ChallengeMode
    {
        try {
            $dungeon = Dungeon::where('challenge_mode_id', $challengeModeStartEvent->getChallengeModeId())->firstOrFail();
        } catch (Exception) {
            throw new DungeonNotSupportedException(
                sprintf('Dungeon with challenge mode ID %d not found', $challengeModeStartEvent->getChallengeModeId()),
            );
        }

        return new ChallengeMode(
            $challengeModeStartEvent->getTimestamp(),
            $dungeon,
            $challengeModeStartEvent->getKeystoneLevel(),
        );
    }

    /**
     * Counts the lines parseCombatLog() would hand to its callback, without parsing them or extracting the archive to disk.
     *
     * @throws InvalidArgumentException
     */
    public function countCombatLogLines(string $filePath): int
    {
        $zip    = null;
        $handle = false;

        try {
            if (Str::endsWith($filePath, '.zip')) {
                $zip = new ZipArchive();
                if ($zip->open($filePath) !== true) {
                    $zip = null;

                    throw new InvalidArgumentException('File is not a valid .zip file');
                }

                $entryName = $zip->getNameIndex(0);
                if ($entryName === false) {
                    throw new InvalidArgumentException('Zip archive does not contain any entries');
                }

                $handle = $zip->getStream($entryName);
            } else {
                $handle = fopen($filePath, 'r');
            }

            if (!$handle) {
                throw new InvalidArgumentException(sprintf('Unable to read file %s', $filePath));
            }

            $lineCount = 0;
            while (fgets($handle) !== false) {
                $lineCount++;
            }

            return $lineCount;
        } finally {
            if ($handle) {
                fclose($handle);
            }

            $zip?->close();
        }
    }

    /**
     * @return Collection<int, string>
     *
     * @throws Exception
     */
    public function getUiMapIds(string $filePath): Collection
    {
        $result = new Collection();

        $this->parseCombatLog($filePath, static function (
            int    $combatLogVersion,
            bool   $advancedLoggingEnabled,
            string $rawEvent,
        ) use ($result) {
            $parsedEvent = new CombatLogEntry($rawEvent)->parseEvent([SpecialEvent::SPECIAL_EVENT_MAP_CHANGE], $combatLogVersion);
            if ($parsedEvent instanceof MapChangeEvent) {
                $result->put($parsedEvent->getUiMapID(), $parsedEvent->getUiMapName());
            }

            return $parsedEvent;
        });

        return $result;
    }

    public function getBoundsFromEvents(string $filePath, Dungeon $dungeon): MapBounds
    {
        $ingameMinX = $ingameMinY = 9999999;
        $ingameMaxX = $ingameMaxY = -9999999;

        $currentDungeon = null;

        $this->parseCombatLog($filePath, function (
            int    $combatLogVersion,
            bool   $advancedLoggingEnabled,
            string $rawEvent,
        ) use (
            &$dungeon,
            &$ingameMinX,
            &$ingameMinY,
            &$ingameMaxX,
            &$ingameMaxY,
            &$currentDungeon
        ) {
            $parsedEvent = new CombatLogEntry($rawEvent)->parseEvent([], $combatLogVersion);
            if ($parsedEvent instanceof ZoneChange) {
                $currentDungeon = $this->dungeonRepository->getByInstanceId($parsedEvent->getZoneId());
            }

            // Only if the current dungeon matches! Otherwise, ignore events
            if ($currentDungeon?->id == $dungeon->id) {
                if ($parsedEvent instanceof AdvancedCombatLogEvent) {
                    $advancedData = $parsedEvent->getAdvancedData();

                    // Skip events if they're the default due to some issue
                    if (abs($advancedData->getPositionX()) < PHP_FLOAT_EPSILON || abs($advancedData->getPositionY()) < PHP_FLOAT_EPSILON) {
                        return $parsedEvent;
                    }

                    if ($advancedData->getUiMapId() === 0) {
                        $ingameMinX = min($ingameMinX, $advancedData->getPositionX());
                        $ingameMinY = min($ingameMinY, $advancedData->getPositionY());
                        $ingameMaxX = max($ingameMaxX, $advancedData->getPositionX());
                        $ingameMaxY = max($ingameMaxY, $advancedData->getPositionY());
                    }
                }
            }

            return $parsedEvent;
        });

        return new MapBounds($ingameMinX, $ingameMinY, $ingameMaxX, $ingameMaxY);
    }

    /**
     * @throws Exception
     */
    public function getResultEventsForChallengeMode(
        string        $combatLogFilePath,
        ?DungeonRoute & $dungeonRoute = null,
    ): Collection {
        try {
            $this->log->getResultEventsForChallengeModeStart(combatLogFilePath: $combatLogFilePath);
            $dungeonRouteFilter          = (new DungeonRouteFilter($this->seasonService, $this->seasonAffixGroupService));
            $combatLogDungeonRouteFilter = new CombatLogDungeonRouteFilter();

            try {
                $this->parseCombatLogStreaming(
                    $combatLogFilePath,
                    function (BaseEvent $baseEvent, int $lineNr) use (
                        &$dungeonRouteFilter,
                        &$combatLogDungeonRouteFilter
                    ) {
                        // If parsing was successful, it generated a dungeonroute, so then construct our filter
                        if ($dungeonRouteFilter->parse($baseEvent, $lineNr) && ($dungeonRoute = $dungeonRouteFilter->getDungeonRoute()) !== null) {
                            $combatLogDungeonRouteFilter->setValidNpcIds(
                                $this->npcRepository->getInUseNpcIds($dungeonRoute->getMappingVersionOrFail()),
                            );
                        }

                        try {
                            $combatLogDungeonRouteFilter->parse($baseEvent, $lineNr);
                        } catch (Throwable $throwable) {
                            $this->log->getResultEventsForChallengeModeFilterParseError(rawEvent: $baseEvent->getRawEvent(), lineNr: $lineNr, throwable: $throwable);

                            throw $throwable;
                        }
                    },
                );
            } catch (AdvancedLogNotEnabledException $e) {
                $this->log->getResultEventsForChallengeModeAdvancedLogNotEnabled(message: $e->getMessage());
            }

            // Output the dungeon route as well
            $dungeonRoute = $dungeonRouteFilter->getDungeonRoute();

            return $combatLogDungeonRouteFilter->getResultEvents();
        } finally {
            $this->log->getResultEventsForChallengeModeEnd();
        }
    }

    /**
     * @throws Exception
     */
    public function getResultEventsForDungeonOrRaid(
        string        $combatLogFilePath,
        ?DungeonRoute & $dungeonRoute = null,
    ): Collection {
        try {
            $this->log->getResultEventsForDungeonOrRaidStart(combatLogFilePath: $combatLogFilePath);
            $dungeonRouteFilter           = (new DungeonRouteFilter($this->seasonService, $this->seasonAffixGroupService));
            $combatLogDungeonOrRaidFilter = new CombatLogDungeonOrRaidFilter();

            $this->parseCombatLogStreaming(
                $combatLogFilePath,
                static function (BaseEvent $baseEvent, int $lineNr) use (&$combatLogDungeonOrRaidFilter, &$dungeonRouteFilter) {
                    $combatLogDungeonOrRaidFilter->parse($baseEvent, $lineNr);

                    // If parsing was successful, it generated a dungeonroute, so then construct our filter
                    $dungeonRouteFilter->parse($baseEvent, $lineNr, false);
                },
            );

            // Output the dungeon route as well
            $dungeonRoute = $dungeonRouteFilter->getDungeonRoute();

            return $combatLogDungeonOrRaidFilter->getResultEvents();
        } finally {
            $this->log->getResultEventsForDungeonOrRaidEnd();
        }
    }

    /**
     * @return string|null Null if the file was not a zip file and was not extracted
     */
    public function extractCombatLog(string $filePath): ?string
    {
        if (!Str::endsWith($filePath, '.zip')) {
            return null;
        }

        $this->log->extractCombatLogExtractingArchiveStart();
        $zip = new ZipArchive();

        try {
            $status = $zip->open($filePath);
            if ($status !== true) {
                $this->log->extractCombatLogInvalidZipFile();

                throw new InvalidArgumentException('File is not a valid .zip file');
            }

            // Use the archive's own entry name rather than guessing it from the outer file name; the two no
            // longer match once the download is saved under a generated temp name (e.g. run_0_segment_1.zip).
            $entryName = $zip->getNameIndex(0);
            if ($entryName === false) {
                $this->log->extractCombatLogInvalidZipFile();

                throw new InvalidArgumentException('Zip archive does not contain any entries');
            }

            $storageDestinationPath = '/tmp';
            if (!File::exists($storageDestinationPath)) {
                File::makeDirectory($storageDestinationPath, 0755, true);
            }

            $zip->extractTo($storageDestinationPath);

            $extractedFilePath = sprintf('%s/%s', $storageDestinationPath, $entryName);
            $this->log->extractCombatLogExtractedArchive(extractedFilePath: $extractedFilePath);
        } finally {
            $zip->close();
            $this->log->extractCombatLogExtractingArchiveEnd();
        }

        return $extractedFilePath;
    }

    public function compressCombatLog(string $filePathToTxt): string
    {
        if (Str::endsWith($filePathToTxt, '.zip')) {
            return $filePathToTxt;
        }

        $targetFilePath = sprintf(
            '%s/%s.zip',
            dirname($filePathToTxt),
            pathinfo($filePathToTxt, PATHINFO_FILENAME),
        );

        $this->log->compressCombatLogCompressingArchiveStart();
        $zip = new ZipArchive();

        try {
            $status = $zip->open($targetFilePath, ZipArchive::CREATE);
            if ($status !== true) {
                $this->log->compressCombatLogInvalidZipFile();

                throw new InvalidArgumentException('Could not create new .zip file');
            }

            $zip->addFile($filePathToTxt, basename($filePathToTxt));

            $this->log->compressCombatLogCompressedArchive(targetFilePath: $targetFilePath);
        } finally {
            $zip->close();
            $this->log->compressCombatLogCompressingArchiveEnd();
        }

        return $targetFilePath;
    }

    /**
     * @throws Exception
     */
    public function parseCombatLog(string $filePath, callable $callback): void
    {
        // Extracts the file if necessary
        $extractedFilePath = $this->extractCombatLog($filePath);

        $targetFilePath = $extractedFilePath ?? $filePath;

        $handle = fopen($targetFilePath, 'r');
        if (!$handle) {
            throw new InvalidArgumentException(sprintf('Unable to read file %s', $targetFilePath));
        }

        $lineNr   = 0;
        $rawEvent = '';

        try {
            $this->log->parseCombatLogParseEventsStart();
            $combatLogVersion         = CombatLogVersion::getLatestRetail();
            $isAdvancedLoggingEnabled = true;
            while (($rawEvent = fgets($handle)) !== false) {
                $rawEvent    = Utf8::toValidUtf8($rawEvent);
                $parsedEvent = $callback($combatLogVersion, $isAdvancedLoggingEnabled, $rawEvent, ++$lineNr);
                if ($parsedEvent instanceof HasCombatLogVersionInterface) {
                    $combatLogVersion         = $parsedEvent->getVersionLong();
                    $isAdvancedLoggingEnabled = $parsedEvent->isAdvancedLogEnabled();
                    $this->log->parseCombatLogParseEventsChangedCombatLogVersion(combatLogVersion: $combatLogVersion, advancedLoggingEnabled: $isAdvancedLoggingEnabled);

                    $this->reportUnregisteredCombatLogVersion($combatLogVersion);
                }
            }
        } catch (RedisException $exception) {
            // A dropped Redis/Valkey connection is a transient infrastructure failure, not a malformed
            // combat log line - the line the reader happened to be on when it hit is not the cause. Let it
            // propagate unwrapped so the caller's retry logic (queue tries/backoff) applies instead of it
            // being reported as a permanent parse failure.
            throw $exception;
        } catch (Exception $exception) {
            $this->log->parseCombatLogParseEventsException(rawEvent: sprintf('%d: %s', $lineNr, $rawEvent), exception: $exception);

            throw new CombatLogParseException($lineNr, trim($rawEvent), $exception->getMessage(), $exception);
        } finally {
            $this->log->parseCombatLogParseEventsEnd();

            fclose($handle);

            // Null when the combat log was handed over unzipped - there is nothing to clean up then
            if ($extractedFilePath !== null && file_exists($extractedFilePath)) {
                unlink($extractedFilePath);
            }
        }
    }

    public function reportUnregisteredCombatLogVersions(string $filePath): void
    {
        $extractedFilePath = $this->extractCombatLog($filePath);

        $targetFilePath = $extractedFilePath ?? $filePath;

        $handle = fopen($targetFilePath, 'r');
        if (!$handle) {
            throw new InvalidArgumentException(sprintf('Unable to read file %s', $targetFilePath));
        }

        $lineNr   = 0;
        $rawEvent = '';

        try {
            while (($rawEvent = fgets($handle)) !== false) {
                $lineNr++;
                // Both COMBAT_LOG_VERSION and RIO_LOG_VERSION; the substring test keeps this pass at ~1% of a full parse
                if (!str_contains($rawEvent, '_LOG_VERSION,')) {
                    continue;
                }
                $rawEvent = Utf8::toValidUtf8($rawEvent);

                $parsedEvent = new CombatLogEntry($rawEvent)->parseEvent([
                    SpecialEvent::SPECIAL_EVENT_COMBAT_LOG_VERSION,
                    SpecialEvent::SPECIAL_EVENT_RIO_LOG_VERSION,
                ]);
                if ($parsedEvent instanceof HasCombatLogVersionInterface) {
                    $this->reportUnregisteredCombatLogVersion($parsedEvent->getVersionLong());
                }
            }
        } catch (RedisException $exception) {
            // A dropped Redis connection is transient, not a bad line: leave it to the caller's retry
            throw $exception;
        } catch (Exception $exception) {
            throw new CombatLogParseException($lineNr, trim((string)$rawEvent), $exception->getMessage(), $exception);
        } finally {
            fclose($handle);

            if ($extractedFilePath !== null && file_exists($extractedFilePath)) {
                unlink($extractedFilePath);
            }
        }
    }

    /**
     * @param Collection<int, string> $rawEvents
     */
    public function saveCombatLogToFile(Collection $rawEvents, string $filePath): bool
    {
        $fileHandle = null;

        try {
            $fileHandle = fopen($filePath, 'w');
            if ($fileHandle === false) {
                return false;
            }

            foreach ($rawEvents as $rawEvent) {
                fwrite($fileHandle, (string)$rawEvent);
            }
        } finally {
            if (is_resource($fileHandle)) {
                fclose($fileHandle);
            }
        }

        return true;
    }

    /**
     * An unregistered build parses with the newest format of its lineage. Reported once per build per
     * day across all workers, so a new patch is noticed without every parsed log alerting on it.
     */
    private function reportUnregisteredCombatLogVersion(int $combatLogVersion): void
    {
        if (CombatLogVersion::isRegistered($combatLogVersion)) {
            return;
        }

        if (Cache::add(sprintf('combatlog:unregistered_combat_log_version:%d', $combatLogVersion), true, Carbon::now()->addDay())) {
            $this->log->parseCombatLogUnregisteredCombatLogVersion(combatLogVersion: $combatLogVersion);
        }
    }
}
