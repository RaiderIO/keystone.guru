<?php

namespace App\Service\CombatLog\FactSet;

use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\CombatLog\SpellProperty;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCategory;
use App\Models\Spell\SpellDungeon;
use App\Service\CombatLog\CombatLogActivityEventServiceInterface;
use App\Service\CombatLog\DataExtractors\Logging\SpellCounterDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\SpellCounter\SpellCounterFacts;
use App\Service\CombatLog\DataExtractors\SpellPropertyObservationBuffer;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Applies the SpellCounter facts of one combat log file: queues an observation per counter on the shared buffer and,
 * once the buffer wrote them, sets the counter bit on every spell the database has (the conditional write decides
 * whether it is news, and only news gets an activity event), then assigns the countered spell to the NPC that cast
 * it, when the spell has no category or an unknown one.
 */
class SpellCounterFactsPersister
{
    public function __construct(
        private readonly SpellCounterDataExtractorLoggingInterface $log,
        private readonly CombatLogActivityEventServiceInterface    $activityEventService,
    ) {
    }

    public function persist(
        SpellCounterFacts              $facts,
        ExtractedDataResult            $result,
        string                         $combatLogFilePath,
        SpellPropertyObservationBuffer $observationBuffer,
    ): void {
        if ($facts->counters === []) {
            return;
        }

        $observations = array_map(static fn(array $row) => [
            'spell_id'   => $row['spell_id'],
            'property'   => SpellProperty::from($row['property']),
            'npc_id'     => $row['npc_id'],
            'dungeon_id' => $row['dungeon_id'],
        ], $facts->counters);

        foreach ($observations as $observation) {
            $observationBuffer->queue($observation['spell_id'], $observation['property'], $combatLogFilePath);
        }

        $observationBuffer->afterFlush(fn(Carbon $observedOn) => $this->applyCounterObservations($result, $observations, $combatLogFilePath, $observedOn));
    }

    /**
     * Runs once the observations are written, so the staleness sweep never sees a property without its observation.
     *
     * @param list<array{spell_id: int, property: SpellProperty, npc_id: int|null, dungeon_id: int}> $observations
     */
    private function applyCounterObservations(ExtractedDataResult $result, array $observations, string $combatLogPath, Carbon $observedOn): void
    {
        /** @var Collection<int, Spell> $spells */
        $spells = Spell::query()
            ->whereIn('id', array_values(array_unique(array_column($observations, 'spell_id'))))
            ->get()
            ->keyBy('id');

        $npcs = $this->loadNpcsWithSpells(array_column($observations, 'npc_id'));

        foreach ($observations as $observation) {
            $this->applyCounterToSpell($result, $spells, $observation['spell_id'], $observation['property'], $combatLogPath, $observedOn);
            $this->assignSpellToNpc($result, $spells, $npcs, $observation, $combatLogPath);
        }
    }

    /**
     * @param Collection<int, Spell> $spells
     */
    private function applyCounterToSpell(
        ExtractedDataResult $result,
        Collection          $spells,
        int                 $spellId,
        SpellProperty       $property,
        string              $combatLogPath,
        Carbon              $observedOn,
    ): void {
        /** @var Spell|null $spell */
        $spell = $spells->get($spellId);
        if ($spell === null) {
            // The observation is kept regardless - the spell may be created by a later combat log
            $this->log->afterExtractSpellNotFound($spellId, $property->value);

            return;
        }

        // The write itself decides whether this counter is news - a check against an in-memory catalog may predate
        // another worker's write and re-emit an event that already exists
        if (!$spell->recordCombatLogProperty($property)) {
            $this->log->afterExtractCounterAlreadyKnown($spellId, $property->value);

            return;
        }

        $this->activityEventService->recordSpellPropertyAdded($spellId, $property, $combatLogPath, $observedOn);

        $result->addedSpellCounter();
    }

    /**
     * A detected counter is proof the NPC casts this spell. Cast-only spells with a nil destination (Lens Flare,
     * Repel, ...) never pass SpellData's assignment gate - which requires a player or buffed-NPC target - so without
     * this the countered spell would be invisible on the NPC's compendium page.
     *
     * @param Collection<int, Spell>                                                           $spells
     * @param Collection<int, Npc>                                                             $npcs
     * @param array{spell_id: int, property: SpellProperty, npc_id: int|null, dungeon_id: int} $observation
     */
    private function assignSpellToNpc(ExtractedDataResult $result, Collection $spells, Collection $npcs, array $observation, string $combatLogPath): void
    {
        $npcId = $observation['npc_id'];

        /** @var Spell|null $spell */
        $spell = $spells->get($observation['spell_id']);

        // Same intent as SpellData's NPC spell gate: a categorized player spell must never be assigned to an NPC -
        // NpcSpell rows are permanent (the staleness sweep only clears counter bits). Unlike that gate, a null
        // category is allowed: spells first created from a combat log carry no category until their Wowhead data is
        // fetched, and the countered spell is often exactly such a spell.
        if ($npcId === null ||
            $spell === null ||
            ($spell->category !== null && $spell->category !== SpellCategory::Unknown->translationKey())) {
            return;
        }

        /** @var Npc|null $npc */
        $npc = $npcs->get($npcId);
        if ($npc === null) {
            return;
        }

        $spellId = $observation['spell_id'];
        if ($npc->npcSpells->contains('spell_id', $spellId)) {
            return;
        }

        // Kept on the loaded NPC so a second observation of the same spell (another property) sees the new row
        $npc->npcSpells->push(NpcSpell::create([
            'npc_id'   => $npcId,
            'spell_id' => $spellId,
        ]));

        // The unique index makes a concurrent worker's insert of the same pair a no-op
        SpellDungeon::query()->insertOrIgnore([
            'spell_id'   => $spellId,
            'dungeon_id' => $observation['dungeon_id'],
        ]);

        CombatLogNpcEvent::create([
            'npc_id'          => $npcId,
            'event_type'      => CombatLogNpcEventType::SpellAssigned,
            'model_class'     => Spell::class,
            'model_id'        => $spellId,
            'combat_log_path' => $combatLogPath,
        ]);

        $result->createdNpcSpell();
        $this->log->afterExtractAssignedCounteredSpellToNpc($npcId, $spellId);
    }

    /**
     * Every NPC the observations name, loaded in one query.
     *
     * @param  array<int|null>      $npcIds
     * @return Collection<int, Npc>
     */
    private function loadNpcsWithSpells(array $npcIds): Collection
    {
        $npcIds = array_values(array_unique(array_filter($npcIds)));
        if ($npcIds === []) {
            return collect();
        }

        return Npc::with('npcSpells')
            ->whereIn('id', $npcIds)
            ->get()
            ->keyBy('id');
    }
}
