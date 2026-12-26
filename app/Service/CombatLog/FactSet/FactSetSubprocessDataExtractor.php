<?php

namespace App\Service\CombatLog\FactSet;

use App\Logic\CombatLog\CombatLogRunDate;
use App\Models\Dungeon;
use App\Models\Spell\Spell as SpellModel;
use App\Service\CombatLog\CombatLogAffixGroupResolver;
use App\Service\CombatLog\CombatLogGameVersionResolver;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\DataExtractors\DataExtractorInterface;
use App\Service\CombatLog\DataExtractors\FileDataExtractorInterface;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthObservation;
use App\Service\CombatLog\DataExtractors\NpcWorth\PullObservation;
use App\Service\CombatLog\DataExtractors\SpellPropertyObservationBuffer;
use App\Service\CombatLog\Dtos\CombatLogRunContextInterface;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\FactSet\Logging\FactSetSubprocessDataExtractorLoggingInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Wotuu\WowCombatLog\BaseEvent;

/**
 * Every extractor the Rust `ingest facts` subprocess ports (NpcWorth, WalkGraph, EncounterMechanic, CreateMissingNpc,
 * SpellData, NpcCharacteristic, SpellCounter, ImmunityBypass), with the file's FactSet taken from the subprocess instead
 * of from every line, and persisted by {@see FactSetApplier} the way the per-line extractors persist it. When the
 * subprocess gives no usable facts, {@see FactSetFileExtractor} reads the file instead, for every section at once, so
 * the file's other extractors and its ParsedCombatLog marker never depend on the binary. A missing binary is reported
 * for the first file of a process only.
 */
class FactSetSubprocessDataExtractor implements DataExtractorInterface, FileDataExtractorInterface
{
    private ?FactSet $factSet = null;

    private ?int $runSeasonId = null;

    /** @var array<int, Carbon|null> run index => when the log says that run was played */
    private array $runAtByRunIndex = [];

    private bool $npcSightingsApplied = false;

    private bool $spellDataApplied = false;

    private bool $npcCharacteristicApplied = false;

    private bool $spellCounterApplied = false;

    private bool $immunityBypassApplied = false;

    public function __construct(
        private readonly FactSetProcessInterface                        $process,
        private readonly FactSetReferenceFactory                        $referenceFactory,
        private readonly FactSetApplier                                 $applier,
        private readonly CombatLogAffixGroupResolver                    $affixGroupResolver,
        private readonly CombatLogServiceInterface                      $combatLogService,
        private readonly FactSetSubprocessDataExtractorLoggingInterface $log,
        private readonly CombatLogGameVersionResolver                   $gameVersionResolver,
    ) {
    }

    public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->factSet                  = null;
        $this->runSeasonId              = null;
        $this->runAtByRunIndex          = [];
        $this->npcSightingsApplied      = false;
        $this->spellDataApplied         = false;
        $this->npcCharacteristicApplied = false;
        $this->spellCounterApplied      = false;
        $this->immunityBypassApplied    = false;
    }

    public function extractData(ExtractedDataResult $result, DataExtractionCurrentDungeon $currentDungeon, BaseEvent $parsedEvent): void
    {
    }

    public function extractFile(ExtractedDataResult $result, string $combatLogFilePath, ?CombatLogRunContextInterface $runContext): void
    {
        $this->runSeasonId = $runContext?->getSeasonId();
        $this->factSet     = $this->combatLogService->withExtractedCombatLog(
            $combatLogFilePath,
            function (string $filePath) use ($combatLogFilePath, $runContext): FactSet {
                $factSet               = $this->extractFacts($filePath, $combatLogFilePath, $runContext);
                $this->runAtByRunIndex = $this->getRunAtByRunIndex($filePath, $factSet, $runContext);

                return $factSet;
            },
        );

        $this->resolveGameVersion($result, $this->factSet);
    }

    public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        if ($this->factSet === null) {
            return;
        }

        $this->applyNpcSightings($result);
        $observationBuffer = new SpellPropertyObservationBuffer();
        $this->applySpellData($result, $combatLogFilePath, $observationBuffer);
        $this->applyNpcCharacteristic($result, $combatLogFilePath, null);
        $this->applySpellCounter($result, $combatLogFilePath, $observationBuffer);
        $this->applyImmunityBypass($result, $combatLogFilePath, $observationBuffer);
        $observationBuffer->flush();

        /** @var array<string, int|null> $affixGroupIds */
        $affixGroupIds = [];
        $this->applier->apply(
            $this->factSet,
            $combatLogFilePath,
            function (int $dungeonId, ?array $affixIds) use (&$affixGroupIds): ?int {
                $key = sprintf('%d|%s', $dungeonId, $affixIds === null ? 'null' : implode(',', $affixIds));
                if (!array_key_exists($key, $affixGroupIds)) {
                    $dungeon             = Dungeon::query()->findOrFail($dungeonId);
                    $affixGroupIds[$key] = $this->affixGroupResolver->resolve($dungeon, $affixIds)?->id;
                }

                return $affixGroupIds[$key];
            },
            $this->runSeasonId,
            $this->runAtByRunIndex,
        );

        $this->factSet         = null;
        $this->runSeasonId     = null;
        $this->runAtByRunIndex = [];
    }

    /**
     * Creates the file's missing NPCs, once per file; {@see FactSetCreateMissingNpcDataExtractor} calls it ahead of
     * the extractors that read them, afterExtract() otherwise.
     */
    public function applyNpcSightings(ExtractedDataResult $result): void
    {
        if ($this->factSet === null || $this->npcSightingsApplied) {
            return;
        }

        $this->npcSightingsApplied = true;
        $this->applier->applyNpcSightings($this->factSet, $result);
    }

    /**
     * Applies the file's spell data, once per file, with its property observations on the given buffer;
     * {@see FactSetSpellDataDataExtractor} calls it at SpellData's place, afterExtract() otherwise, with a buffer it
     * flushes itself.
     */
    public function applySpellData(ExtractedDataResult $result, string $combatLogFilePath, SpellPropertyObservationBuffer $observationBuffer): void
    {
        if ($this->factSet === null || $this->spellDataApplied) {
            return;
        }

        $this->applyNpcSightings($result);
        $this->spellDataApplied = true;
        $this->applier->applySpellData($this->factSet, $result, $combatLogFilePath, $observationBuffer);
    }

    /**
     * Applies the file's NPC characteristics, once per file, after its spell data;
     * {@see FactSetNpcCharacteristicDataExtractor} calls it at NpcCharacteristic's place, afterExtract() otherwise.
     *
     * @param Collection<int, SpellModel>|null $conclusiveSpells the conclusive characteristic spells; null reads them now
     */
    public function applyNpcCharacteristic(ExtractedDataResult $result, string $combatLogFilePath, ?Collection $conclusiveSpells): void
    {
        if ($this->factSet === null || $this->npcCharacteristicApplied) {
            return;
        }

        $this->applyNpcSightings($result);
        $this->npcCharacteristicApplied = true;
        $this->applier->applyNpcCharacteristic($this->factSet, $result, $combatLogFilePath, $conclusiveSpells);
    }

    /**
     * Applies the file's spell counters, once per file, with their observations on the given buffer after the spell
     * data's; {@see FactSetSpellCounterDataExtractor} calls it at SpellCounter's place, afterExtract() otherwise.
     */
    public function applySpellCounter(ExtractedDataResult $result, string $combatLogFilePath, SpellPropertyObservationBuffer $observationBuffer): void
    {
        if ($this->factSet === null || $this->spellCounterApplied) {
            return;
        }

        $this->applySpellData($result, $combatLogFilePath, $observationBuffer);
        $this->spellCounterApplied = true;
        $this->applier->applySpellCounter($this->factSet, $result, $combatLogFilePath, $observationBuffer);
    }

    /**
     * Applies the file's immunity bypasses, once per file, with their property observations on the given buffer;
     * {@see FactSetImmunityBypassDataExtractor} calls it at ImmunityBypass's place, afterExtract() otherwise, with a
     * buffer it flushes itself.
     */
    public function applyImmunityBypass(ExtractedDataResult $result, string $combatLogFilePath, SpellPropertyObservationBuffer $observationBuffer): void
    {
        if ($this->factSet === null || $this->immunityBypassApplied) {
            return;
        }

        $this->applySpellData($result, $combatLogFilePath, $observationBuffer);
        $this->immunityBypassApplied = true;
        $this->applier->applyImmunityBypass($this->factSet, $result, $combatLogFilePath, $observationBuffer);
    }

    /**
     * The game version every row of the file records, the way the per-line extraction resolves it from the last line
     * that named a dungeon; the lines may not have been read at all.
     */
    private function resolveGameVersion(ExtractedDataResult $result, FactSet $factSet): void
    {
        if ($factSet->lastDungeon === null) {
            return;
        }

        $dungeon = Dungeon::query()->find($factSet->lastDungeon->dungeonId);
        if ($dungeon === null) {
            return;
        }

        $result->setGameVersionId($this->gameVersionResolver->resolveGameVersionId($dungeon, $factSet->lastDungeon->projectId));
    }

    /**
     * A file of one run is dated by its first line; only a file of several runs is read again to date each one.
     *
     * @return array<int, Carbon|null> run index => run date
     */
    private function getRunAtByRunIndex(string $filePath, FactSet $factSet, ?CombatLogRunContextInterface $runContext): array
    {
        $runIndices = array_map(
            static fn(NpcWorthObservation|PullObservation $row) => $row->runIndex,
            [...$factSet->npcWorth->npcRows, ...$factSet->npcWorth->pullRows],
        );
        if ($runIndices === []) {
            return [];
        }

        if (max($runIndices) === 0) {
            return [0 => CombatLogRunDate::fromFile($filePath)];
        }

        return new NpcWorthRunDateScanner($this->combatLogService, $this->gameVersionResolver)->scan($filePath, $runContext);
    }

    private function extractFacts(string $filePath, string $combatLogFilePath, ?CombatLogRunContextInterface $runContext): FactSet
    {
        $reference   = $this->referenceFactory->create();
        $runKeyLevel = $runContext?->getKeyLevel();
        $runAffixIds = $runContext === null ? null : array_values(array_map(intval(...), $runContext->getAffixIds()));

        try {
            return $this->process->extract($filePath, $reference, $runKeyLevel, $runAffixIds);
        } catch (FactSetBinaryMissingException $exception) {
            if (!$exception->alreadyReported) {
                $this->log->extractFileBinaryMissingFallingBack(combatLogFilePath: $combatLogFilePath, cause: $exception->getMessage());
            }
        } catch (FactSetSchemaUnavailableException $exception) {
            if (!$exception->alreadyReported) {
                $this->log->extractFileSchemaUnavailableFallingBack(combatLogFilePath: $combatLogFilePath, cause: $exception->getMessage());
            }
        } catch (FactSetProcessException $exception) {
            $this->log->extractFileSubprocessFailedFallingBack(combatLogFilePath: $combatLogFilePath, cause: $exception->getMessage());
        }

        return new FactSetFileExtractor($reference)->extract($filePath, $runKeyLevel, $runAffixIds);
    }
}
