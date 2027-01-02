<?php

namespace App\Service\CombatLog;

use App\Models\CombatLog\CombatLogAnalyze;
use App\Models\CombatLog\CombatLogAnalyzeStatus;
use App\Models\CombatLog\ParsedCombatLog;
use App\Models\Dungeon;
use App\Repositories\Interfaces\CombatLog\ParsedCombatLogRepositoryInterface;
use App\Service\CombatLog\DataExtractors\DataExtractorFactoryInterface;
use App\Service\CombatLog\DataExtractors\DataExtractorInterface;
use App\Service\CombatLog\DataExtractors\FileDataExtractorInterface;
use App\Service\CombatLog\Dtos\CombatLogRunContextInterface;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\Logging\CombatLogDataExtractionServiceLoggingInterface;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Throwable;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatLogEntry;
use Wotuu\WowCombatLog\SpecialEvents\CombatLogVersion as CombatLogVersionEvent;
use Wotuu\WowCombatLog\SpecialEvents\Interfaces\HasCombatLogDungeonContextInterface;
use Wotuu\WowCombatLog\SpecialEvents\RioLogVersion;
use Wotuu\WowCombatLog\SpecialEvents\ZoneChange;

class CombatLogDataExtractionService implements CombatLogDataExtractionServiceInterface
{
    /**
     * @var int[] Additional NPC IDs that are summoned but do not have a SUMMON combat log event.
     */
    public const SUMMONED_NPC_IDS = [
        // Storm, Earth and Fire talent (Monk)
        69791,
        // Fire Spirit
        69792,
        // Earth Spirit
    ];

    /** @var Collection<int, DataExtractorInterface> */
    private readonly Collection $dataExtractors;

    /** @var Collection<int, DataExtractorInterface> the extractors that are handed every line */
    private readonly Collection $lineDataExtractors;

    /** @var Collection<int, FileDataExtractorInterface> */
    private readonly Collection $fileDataExtractors;

    public function __construct(
        private readonly CombatLogServiceInterface                      $combatLogService,
        private readonly CombatLogAffixGroupResolver                    $affixGroupResolver,
        private readonly ParsedCombatLogRepositoryInterface             $parsedCombatLogRepository,
        private readonly CombatLogDataExtractionServiceLoggingInterface $log,
        DataExtractorFactoryInterface                                   $dataExtractorFactory,
        private readonly CombatLogGameVersionResolver                   $gameVersionResolver,
    ) {
        $this->dataExtractors     = $dataExtractorFactory->createExtractors();
        $this->lineDataExtractors = $this->dataExtractors->reject(static fn(DataExtractorInterface $dataExtractor) => $dataExtractor instanceof FileDataExtractorInterface)->values();
        /** @var Collection<int, FileDataExtractorInterface> $fileDataExtractors */
        $fileDataExtractors       = $this->dataExtractors->filter(static fn(DataExtractorInterface $dataExtractor) => $dataExtractor instanceof FileDataExtractorInterface)->values();
        $this->fileDataExtractors = $fileDataExtractors;
    }

    public function extractData(
        string                        $filePath,
        ?bool                         $force = null,
        ?callable                     $onProcessLine = null,
        ?CombatLogRunContextInterface $runContext = null,
    ): ?ExtractedDataResult {
        $force ??= false;

        if (!$force && $this->parsedCombatLogRepository->exists(['combat_log_path' => $filePath])) {
            return null;
        }

        $result = new ExtractedDataResult();

        foreach ($this->dataExtractors as $dataExtractor) {
            $dataExtractor->beforeExtract($result, $filePath);
        }

        if ($this->lineDataExtractors->isNotEmpty() || $onProcessLine !== null) {
            $this->extractLines($result, $filePath, $onProcessLine, $runContext);
        } else {
            $this->combatLogService->reportUnregisteredCombatLogVersions($filePath);
        }

        foreach ($this->fileDataExtractors as $fileDataExtractor) {
            $fileDataExtractor->extractFile($result, $filePath, $runContext);
        }

        foreach ($this->dataExtractors as $dataExtractor) {
            $dataExtractor->afterExtract($result, $filePath);
        }

        if (!$force) {
            ParsedCombatLog::insert([
                'combat_log_path' => $filePath,
                'game_version_id' => $result->getGameVersionId(),
                'extracted_data'  => true,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
        }

        return $result;
    }

    private function extractLines(
        ExtractedDataResult           $result,
        string                        $filePath,
        ?callable                     $onProcessLine,
        ?CombatLogRunContextInterface $runContext,
    ): void {
        $currentDungeon = null;
        $projectId      = null;

        $this->combatLogService->parseCombatLog($filePath, function (
            int    $combatLogVersion,
            bool   $advancedLoggingEnabled,
            string $rawEvent,
            int    $lineNr,
        ) use ($result, &$currentDungeon, &$projectId, $onProcessLine, $runContext) {
            // We don't care if there's no advanced logging enabled!
            if (!$advancedLoggingEnabled) {
                return null;
            }

            $this->log->addContext('lineNr', [
                'combatLogVersion' => $combatLogVersion,
                'rawEvent'         => trim($rawEvent),
                'lineNr'           => $lineNr,
            ]);

            $combatLogEntry = (new CombatLogEntry($rawEvent));

            $parsedEvent = $combatLogEntry->parseEvent([], $combatLogVersion);

            if ($onProcessLine !== null) {
                $onProcessLine($lineNr, $parsedEvent);
            }

            if ($parsedEvent === null) {
                return null;
            }

            // This shouldn't be called - it throws an exception before when this happens?
            if ($combatLogEntry->getParsedTimestamp() === null) {
                $this->log->extractDataTimestampNotSet();

                return null;
            }

            if ($parsedEvent instanceof CombatLogVersionEvent || $parsedEvent instanceof RioLogVersion) {
                $projectId = $parsedEvent->getProjectID();
            }

            // Override the current data if we can, otherwise default back to whatever we parsed before
            $newDungeon = $this->extractDungeon($currentDungeon, $parsedEvent, $projectId, $runContext);
            if ($newDungeon !== null) {
                $currentDungeon = $newDungeon;
                $result->setGameVersionId($this->gameVersionResolver->resolveGameVersionId($currentDungeon->dungeon, $projectId));
            }

            if ($currentDungeon === null) {
                $this->log->extractDataDungeonNotSet();

                return $parsedEvent;
            }

            foreach ($this->lineDataExtractors as $dataExtractor) {
                $dataExtractor->extractData($result, $currentDungeon, $parsedEvent);
            }

            return $parsedEvent;
        });

        // Remove the lineNr context since we stopped parsing lines, don't let the last line linger in the context
        $this->log->removeContext('lineNr');
    }

    private function extractDungeon(
        ?DataExtractionCurrentDungeon $currentDungeon,
        BaseEvent                     $parsedEvent,
        ?int                          $projectId,
        ?CombatLogRunContextInterface $runContext = null,
    ): ?DataExtractionCurrentDungeon {
        $result = null;

        if ($parsedEvent instanceof HasCombatLogDungeonContextInterface) {
            $dungeon  = $this->gameVersionResolver->findDungeon('challenge_mode_id', $parsedEvent->getChallengeModeID(), $projectId) ?? throw (new ModelNotFoundException())->setModel(Dungeon::class);
            $keyLevel = $parsedEvent->getKeyLevel() ?? $runContext?->getKeyLevel();
            $affixIds = $parsedEvent->getAffixIDs() ?? $runContext?->getAffixIds();

            // A RIO_LOG_VERSION header names the dungeon but not the key: in segments joined into one file it
            // continues the run of the CHALLENGE_MODE_START before it
            if ($keyLevel === null && $currentDungeon?->dungeon->id === $dungeon->id) {
                return $currentDungeon;
            }

            $affixIds   = $affixIds === null ? null : array_values(array_map(intval(...), $affixIds));
            $affixGroup = $this->affixGroupResolver->resolve($dungeon, $affixIds);

            $result = new DataExtractionCurrentDungeon($dungeon, $keyLevel, $affixGroup, $affixIds, $runContext?->getSeasonId());

            $this->log->extractDataSetDungeon(
                dungeonName: __($dungeon->name, [], 'en_US'),
                keyLevel: $keyLevel,
                affixGroup: $affixGroup?->getTextAttribute(),
            );
        } elseif ($parsedEvent instanceof ZoneChange) {
            if ($currentDungeon?->keyLevel !== null) {
                $this->log->extractDataSetZoneFailedChallengeModeActive();
            } else {
                $dungeon = $this->gameVersionResolver->findDungeon('map_id', $parsedEvent->getZoneId(), $projectId);

                if ($dungeon === null) {
                    $this->log->extractDataZoneChangeDungeonNotFound(zoneId: $parsedEvent->getZoneId(), zoneName: $parsedEvent->getZoneName());
                } else {
                    $result = new DataExtractionCurrentDungeon($dungeon, runSeasonId: $runContext?->getSeasonId());

                    $this->log->extractDataZoneChangeSetZone(dungeonName: __($dungeon->name, [], 'en_US'));
                }
            }
        }

        return $result;
    }

    public function extractDataAsync(string $filePath, CombatLogAnalyze $combatLogAnalyze): ?ExtractedDataResult
    {
        $result = null;

        try {
            $this->log->extractDataAsyncStart(filePath: $filePath, id: $combatLogAnalyze->id);

            $this->log->extractDataAsyncVerifying();
            $combatLogAnalyze->update([
                'status' => CombatLogAnalyzeStatus::Verifying,
            ]);

            try {
                $totalLines = $this->combatLogService->countCombatLogLines($filePath);
            } catch (Exception $e) {
                $this->log->extractDataAsyncVerifyError(e: $e);

                $combatLogAnalyze->update([
                    'status' => CombatLogAnalyzeStatus::Error,
                    'error'  => __('services.combatlogservice.analyze_combat_log.verify_error', [
                        'error' => $e->getMessage(),
                    ]),
                ]);

                return null;
            }

            try {
                $this->log->extractDataAsyncProcessing();
                $combatLogAnalyze->update([
                    'status' => CombatLogAnalyzeStatus::Processing,
                ]);

                $result = $this->extractData($filePath, false, function (int $lineNr) use ($totalLines, $combatLogAnalyze) {
                    $progressPercent = (int)(($lineNr / $totalLines) * 100);
                    if ($progressPercent !== $combatLogAnalyze->percent_completed && $progressPercent % 5 === 0) {
                        $this->log->extractDataAsyncAnalyzeProgress(progressPercent: $progressPercent, lineNr: $lineNr, totalLines: $totalLines);

                        $combatLogAnalyze->update([
                            'percent_completed' => $progressPercent,
                        ]);
                    }
                });
                $this->log->extractDataAsyncCompleted();

                $combatLogAnalyze->update([
                    'percent_completed' => 100,
                    'result'            => json_encode($result?->toArray()),
                    'status'            => CombatLogAnalyzeStatus::Completed,
                ]);
            } catch (Throwable $e) {
                // Throwable, not Exception: lazy AdvancedData parsing surfaces malformed-GUID
                // TypeErrors here (on first getter access during extraction) rather than in the
                // verify pass above, and those must mark the analysis as errored too
                $this->log->extractDataAsyncAnalyzeError(e: $e);

                $combatLogAnalyze->update([
                    'status' => CombatLogAnalyzeStatus::Error,
                    'error'  => __('services.combatlogservice.analyze_combat_log.processing_error', [
                        'error' => $e->getMessage(),
                    ]),
                ]);

                return null;
            }
        } finally {
            $this->log->extractDataAsyncEnd();
        }

        return $result;
    }
}
