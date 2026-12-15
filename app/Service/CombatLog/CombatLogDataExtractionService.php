<?php

namespace App\Service\CombatLog;

use App\Models\CombatLog\CombatLogAnalyze;
use App\Models\CombatLog\CombatLogAnalyzeStatus;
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

    /**
     * WoW's WOW_PROJECT_ID (the PROJECT_ID of a COMBAT_LOG_VERSION line) to the game versions that client plays,
     * most likely first.
     */
    private const array PROJECT_GAME_VERSIONS = [
        1  => [GameVersion::GAME_VERSION_RETAIL, GameVersion::GAME_VERSION_LEGION_REMIX, GameVersion::GAME_VERSION_BETA],
        2  => [GameVersion::GAME_VERSION_CLASSIC_ERA, GameVersion::GAME_VERSION_SOD],
        5  => [GameVersion::GAME_VERSION_TBC],
        11 => [GameVersion::GAME_VERSION_WRATH],
        14 => [GameVersion::GAME_VERSION_CATA],
        19 => [GameVersion::GAME_VERSION_MOP],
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

        $currentDungeon = null;
        $projectId      = null;

        $result = new ExtractedDataResult();

        foreach ($this->dataExtractors as $dataExtractor) {
            $dataExtractor->beforeExtract($result, $filePath);
        }

        $this->combatLogService->parseCombatLog($filePath, function (
            int    $combatLogVersion,
            bool   $advancedLoggingEnabled,
            string $rawEvent,
            int    $lineNr,
        ) use (&$result, &$currentDungeon, &$projectId, $onProcessLine, $runContext) {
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
                $result->setGameVersionId($this->resolveGameVersionId($currentDungeon->dungeon, $projectId));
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

    /**
     * The game version of a log of this dungeon: the log's project narrows it to one game version or a few, and the
     * game versions that map the dungeon (every row sharing its map id) pick among those. When more than one still
     * fits nothing in the log tells them apart - Classic Era and Season of Discovery share project 2 and their 1.15
     * builds - so the game version is unknown. The Retail project is the exception: live Retail is its only source at
     * scale, so Retail wins over Beta or Legion Remix. An unknown project gets no game version either.
     */
    private function resolveGameVersionId(Dungeon $dungeon, ?int $projectId): ?int
    {
        $candidateGameVersionIds = $this->getCandidateGameVersionIds($projectId);
        if (empty($candidateGameVersionIds)) {
            return null;
        }

        $mappedGameVersionIds = Dungeon::query()->where('map_id', $dungeon->map_id)->get()
            ->flatMap(static fn(Dungeon $sibling) => $sibling->loadMappingVersions()->mappingVersions->pluck('game_version_id'))
            ->unique();

        $matchingGameVersionIds = array_values(array_filter(
            $candidateGameVersionIds,
            static fn(int $gameVersionId) => $mappedGameVersionIds->contains($gameVersionId),
        ));

        $retailGameVersionId = GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL];

        return match (true) {
            count($matchingGameVersionIds) === 1                                    => $matchingGameVersionIds[0],
            in_array($retailGameVersionId, $matchingGameVersionIds, true)           => $retailGameVersionId,
            empty($matchingGameVersionIds) && count($candidateGameVersionIds) === 1 => $candidateGameVersionIds[0],
            default                                                                 => null,
        };
    }

    /**
     * @return list<int>
     */
    private function getCandidateGameVersionIds(?int $projectId): array
    {
        return array_map(
            static fn(string $key) => GameVersion::ALL[$key],
            self::PROJECT_GAME_VERSIONS[$projectId] ?? [],
        );
    }

    /**
     * Several dungeon rows can share a map or challenge mode id (`naxxramas` and `naxxramas_classic`); the one with a
     * mapping version of the log's game version wins. A non-Retail log never falls back to a Retail-only row.
     */
    private function findDungeon(string $column, int $value, ?int $projectId): ?Dungeon
    {
        /** @var \Illuminate\Database\Eloquent\Collection<int, Dungeon> $dungeons */
        $dungeons = Dungeon::query()->where($column, $value)->orderBy('id')->get();
        if ($dungeons->count() <= 1) {
            return $dungeons->first();
        }

        $candidateGameVersionIds = $this->getCandidateGameVersionIds($projectId);
        $retailGameVersionId     = GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL];

        foreach ($candidateGameVersionIds as $gameVersionId) {
            $dungeon = $dungeons->first(static fn(Dungeon $dungeon) => $dungeon->loadMappingVersions()->mappingVersions->contains('game_version_id', $gameVersionId));
            if ($dungeon !== null) {
                return $dungeon;
            }
        }

        if (!empty($candidateGameVersionIds) && !in_array($retailGameVersionId, $candidateGameVersionIds, true)) {
            return $dungeons->first(static fn(Dungeon $dungeon) => $dungeon->loadMappingVersions()->mappingVersions->contains(
                static fn($mappingVersion) => $mappingVersion->game_version_id !== $retailGameVersionId,
            )) ?? $dungeons->first();
        }

        return $dungeons->first();
    }

    private function extractDungeon(
        ?DataExtractionCurrentDungeon $currentDungeon,
        BaseEvent                     $parsedEvent,
        ?int                          $projectId,
        ?CombatLogRunContextInterface $runContext = null,
    ): ?DataExtractionCurrentDungeon {
        $result = null;

        if ($parsedEvent instanceof HasCombatLogDungeonContextInterface) {
            $dungeon  = $this->findDungeon('challenge_mode_id', $parsedEvent->getChallengeModeID(), $projectId) ?? throw (new ModelNotFoundException())->setModel(Dungeon::class);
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
                $dungeon = $this->findDungeon('map_id', $parsedEvent->getZoneId(), $projectId);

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
