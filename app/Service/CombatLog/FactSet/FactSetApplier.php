<?php

namespace App\Service\CombatLog\FactSet;

use App\Models\CombatLog\CombatLogEncounterObservation;
use App\Models\Spell\Spell as SpellModel;
use App\Repositories\Swoole\Interfaces\SpellRepositorySwooleInterface;
use App\Service\CombatLog\DataExtractors\SpellPropertyObservationBuffer;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use JsonException;

/**
 * Persists every section of a combat log file's FactSet. The NPC sightings go first, on their own
 * ({@see applyNpcSightings()}), since the extractors that still read lines need the NPCs they create. The spell
 * data goes second, at SpellData's place ({@see applySpellData()}): its NPC spells need those NPCs, and its property
 * observations share the buffer the extractors that still read lines write to.
 *
 * Of the other sections, a failure retries the whole file, so the sections whose
 * writes skip what an earlier attempt stored (NpcWorth's insertOrIgnore) go first, and the plain inserts of
 * EncounterMechanic and WalkGraph, which would store a retried file twice, go last, in one transaction on the
 * combatlog connection both tables live on. The sections share no rows, so the
 * order only matters to a retry: the per-line extractors of
 * {@see \App\Service\CombatLog\DataExtractors\DataExtractorFactory} persist WalkGraph, EncounterMechanic, NpcWorth.
 */
class FactSetApplier
{
    private readonly SpellCounterFactsPersister $spellCounterFactsPersister;

    public function __construct(
        private readonly WalkGraphFactsPersister         $walkGraphFactsPersister,
        private readonly EncounterMechanicFactsPersister $encounterMechanicFactsPersister,
        private readonly NpcWorthFactsPersister          $npcWorthFactsPersister,
        private readonly CreateMissingNpcFactsPersister  $createMissingNpcFactsPersister,
        private readonly SpellDataFactsPersister         $spellDataFactsPersister,
        private readonly NpcCharacteristicFactsPersister $npcCharacteristicFactsPersister,
        private readonly ImmunityBypassFactsPersister    $immunityBypassFactsPersister,
        ?SpellCounterFactsPersister                      $spellCounterFactsPersister = null,
    ) {
        $this->spellCounterFactsPersister = $spellCounterFactsPersister ?? app(SpellCounterFactsPersister::class);
    }

    public function applyNpcSightings(FactSet $factSet, ExtractedDataResult $result): void
    {
        $this->createMissingNpcFactsPersister->persist($factSet->createMissingNpc, $result);
    }

    /**
     * Queues the property observations on the buffer; whoever flushes it applies the properties.
     */
    public function applySpellData(FactSet $factSet, ExtractedDataResult $result, string $combatLogFilePath, SpellPropertyObservationBuffer $observationBuffer): void
    {
        $this->spellDataFactsPersister->persist($factSet->spellData, $result, $combatLogFilePath, $observationBuffer);
    }

    /**
     * The NPC characteristics, at NpcCharacteristic's place: after the NPC sightings, which create the NPCs it reads.
     *
     * @param Collection<int, SpellModel>|null $conclusiveSpells the conclusive characteristic spells; null reads them now
     */
    public function applyNpcCharacteristic(FactSet $factSet, ExtractedDataResult $result, string $combatLogFilePath, ?Collection $conclusiveSpells): void
    {
        $this->npcCharacteristicFactsPersister->persist(
            $factSet->npcCharacteristic,
            $conclusiveSpells ?? $this->npcCharacteristicFactsPersister->loadConclusiveSpells(app(SpellRepositorySwooleInterface::class)),
            $result,
            $combatLogFilePath,
        );
    }

    /**
     * Queues the immunity bypasses as property observations on the buffer; whoever flushes it applies them.
     */
    public function applyImmunityBypass(FactSet $factSet, ExtractedDataResult $result, string $combatLogFilePath, SpellPropertyObservationBuffer $observationBuffer): void
    {
        $this->immunityBypassFactsPersister->persist($factSet->immunityBypass, $result, $combatLogFilePath, $observationBuffer);
    }

    /**
     * Every section but the NPC sightings, the spell data and the immunity bypasses.
     *
     * @param callable(int, list<int>|null): ?int $resolveAffixGroupId dungeon id and affix ids => affix group id
     * @param int|null                            $seasonId            the season the run context says the run was played in
     * @param array<int, Carbon|null>             $runAtByRunIndex     run index => when the log says that run was played
     *
     * @throws JsonException
     */
    public function apply(FactSet $factSet, string $combatLogFilePath, callable $resolveAffixGroupId, ?int $seasonId = null, array $runAtByRunIndex = []): void
    {
        $this->npcWorthFactsPersister->persist($factSet->npcWorth, $combatLogFilePath, $resolveAffixGroupId, $seasonId, $runAtByRunIndex);
        DB::connection((new CombatLogEncounterObservation())->getConnectionName())->transaction(function () use ($factSet, $combatLogFilePath, $resolveAffixGroupId): void {
            $this->encounterMechanicFactsPersister->persist($factSet->encounterMechanic, $combatLogFilePath, $resolveAffixGroupId);
            $this->walkGraphFactsPersister->persist($factSet->walkGraph, $combatLogFilePath);
        });
    }

    /**
     * Queues the counter observations on the buffer, after the spell data's; whoever flushes it applies the counters.
     */
    public function applySpellCounter(FactSet $factSet, ExtractedDataResult $result, string $combatLogFilePath, SpellPropertyObservationBuffer $observationBuffer): void
    {
        $this->spellCounterFactsPersister->persist($factSet->spellCounter, $result, $combatLogFilePath, $observationBuffer);
    }
}
