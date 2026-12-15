<?php

namespace App\Service\CombatLog;

use App\Models\CombatLog\CombatLogAnalyze;
use App\Models\CombatLog\CombatLogAnalyzeStatus;
use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\CombatLog\ParsedCombatLog;
use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Repositories\Interfaces\CombatLog\ParsedCombatLogRepositoryInterface;
use App\Service\CombatLog\DataExtractors\DataExtractorFactoryInterface;
use App\Service\CombatLog\DataExtractors\DataExtractorInterface;
use App\Service\CombatLog\DataExtractors\FileDataExtractorInterface;
use App\Service\CombatLog\Dtos\CombatLogRunContextInterface;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\Logging\CombatLogDataExtractionServiceLoggingInterface;
use Exception;
use Illuminate\Support\Collection;
use Throwable;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatLogEntry;
use Wotuu\WowCombatLog\CombatLogVersion;
use Wotuu\WowCombatLog\SpecialEvents\Interfaces\HasCombatLogDungeonContextInterface;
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

        $currentDungeon       = null;
        $lastCombatLogVersion = null;
        $npcEventIdBefore     = (int)CombatLogNpcEvent::query()->max('id');
        $spellEventIdBefore   = (int)CombatLogSpellEvent::query()->max('id');

        $result = new ExtractedDataResult();

        foreach ($this->dataExtractors as $dataExtractor) {
            $dataExtractor->beforeExtract($result, $filePath);
        }

        $this->combatLogService->parseCombatLog($filePath, function (
            int    $combatLogVersion,
            bool   $advancedLoggingEnabled,
            string $rawEvent,
            int    $lineNr,
        ) use (&$result, &$currentDungeon, &$lastCombatLogVersion, $onProcessLine, $runContext) {
            // We don't care if there's no advanced logging enabled!
            if (!$advancedLoggingEnabled) {
                return null;
            }

            $this->log->addContext('lineNr', [
                'combatLogVersion' => $combatLogVersion,
                'rawEvent'         => trim($rawEvent),
                'lineNr'           => $lineNr,
            ]);

            $lastCombatLogVersion = $combatLogVersion;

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

            // Override the current data if we can, otherwise default back to whatever we parsed before
            $currentDungeon = $this->extractDungeon($currentDungeon, $parsedEvent, $runContext) ?? $currentDungeon;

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

        foreach ($this->fileDataExtractors as $fileDataExtractor) {
            $fileDataExtractor->extractFile($result, $filePath, $runContext);
        }

        foreach ($this->dataExtractors as $dataExtractor) {
            $dataExtractor->afterExtract($result, $filePath);
        }

        $gameVersionId = $currentDungeon === null ? null : $this->resolveGameVersionId($currentDungeon->dungeon, $lastCombatLogVersion);
        if ($gameVersionId !== null) {
            $this->recordEventGameVersion($filePath, $gameVersionId, $npcEventIdBefore, $spellEventIdBefore);
        }

        if (!$force) {
            ParsedCombatLog::insert([
                'combat_log_path' => $filePath,
                'game_version_id' => $gameVersionId,
                'extracted_data'  => true,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
        }

        return $result;
    }

    /**
     * A dungeon row can carry mapping versions of several game versions; only the log's own client tells them apart,
     * and its combat log version only distinguishes Retail from the Classic family.
     */
    private function resolveGameVersionId(Dungeon $dungeon, ?int $combatLogVersion): ?int
    {
        $retailGameVersionId = GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL];
        $gameVersionIds      = $dungeon->loadMappingVersions()->mappingVersions->pluck('game_version_id')->unique();

        $isRetailLog = $combatLogVersion !== null && $combatLogVersion >= CombatLogVersion::RETAIL_10_1_0;
        if ($isRetailLog && $gameVersionIds->contains($retailGameVersionId)) {
            return $retailGameVersionId;
        }

        return $gameVersionIds->first(static fn(int $gameVersionId) => $gameVersionId !== $retailGameVersionId)
            ?? $gameVersionIds->first();
    }

    /**
     * Every event an extractor wrote for this log carries its path and an id above the highest one before the
     * extraction started; events of other logs extracted at the same time carry a different path.
     */
    private function recordEventGameVersion(string $filePath, int $gameVersionId, int $npcEventIdBefore, int $spellEventIdBefore): void
    {
        CombatLogNpcEvent::query()
            ->where('id', '>', $npcEventIdBefore)
            ->where('combat_log_path', $filePath)
            ->whereNull('game_version_id')
            ->update(['game_version_id' => $gameVersionId]);

        CombatLogSpellEvent::query()
            ->where('id', '>', $spellEventIdBefore)
            ->where('combat_log_path', $filePath)
            ->whereNull('game_version_id')
            ->update(['game_version_id' => $gameVersionId]);
    }

    private function extractDungeon(
        ?DataExtractionCurrentDungeon $currentDungeon,
        BaseEvent                     $parsedEvent,
        ?CombatLogRunContextInterface $runContext = null,
    ): ?DataExtractionCurrentDungeon {
        $result = null;

        if ($parsedEvent instanceof HasCombatLogDungeonContextInterface) {
            $dungeon  = Dungeon::where('challenge_mode_id', $parsedEvent->getChallengeModeID())->firstOrFail();
            $keyLevel = $parsedEvent->getKeyLevel() ?? $runContext?->getKeyLevel();
            $affixIds = $parsedEvent->getAffixIDs() ?? $runContext?->getAffixIds();

            // A RIO_LOG_VERSION header names the dungeon but not the key: in segments joined into one file it
            // continues the run of the CHALLENGE_MODE_START before it
            if ($keyLevel === null && $currentDungeon?->dungeon->id === $dungeon->id) {
                return $currentDungeon;
            }

            $affixIds   = $affixIds === null ? null : array_values(array_map(intval(...), $affixIds));
            $affixGroup = $this->affixGroupResolver->resolve($dungeon, $affixIds);

            $result = new DataExtractionCurrentDungeon($dungeon, $keyLevel, $affixGroup, $affixIds);

            $this->log->extractDataSetDungeon(
                __($dungeon->name, [], 'en_US'),
                $keyLevel,
                $affixGroup?->getTextAttribute(),
            );
        } elseif ($parsedEvent instanceof ZoneChange) {
            if ($currentDungeon?->keyLevel !== null) {
                $this->log->extractDataSetZoneFailedChallengeModeActive();
            } else {
                $dungeon = Dungeon::firstWhere('map_id', $parsedEvent->getZoneId());

                if ($dungeon === null) {
                    $this->log->extractDataZoneChangeDungeonNotFound($parsedEvent->getZoneId(), $parsedEvent->getZoneName());
                } else {
                    $result = new DataExtractionCurrentDungeon($dungeon);

                    $this->log->extractDataZoneChangeSetZone(__($dungeon->name, [], 'en_US'));
                }
            }
        }

        return $result;
    }

    public function extractDataAsync(string $filePath, CombatLogAnalyze $combatLogAnalyze): ?ExtractedDataResult
    {
        $result = null;

        try {
            $this->log->extractDataAsyncStart($filePath, $combatLogAnalyze->id);

            $this->log->extractDataAsyncVerifying();
            $combatLogAnalyze->update([
                'status' => CombatLogAnalyzeStatus::Verifying,
            ]);

            try {
                $totalLines = $this->combatLogService->countCombatLogLines($filePath);
            } catch (Exception $e) {
                $this->log->extractDataAsyncVerifyError($e);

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
                        $this->log->extractDataAsyncAnalyzeProgress($progressPercent, $lineNr, $totalLines);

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
                $this->log->extractDataAsyncAnalyzeError($e);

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
