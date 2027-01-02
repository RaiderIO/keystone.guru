<?php

namespace App\Service\CombatLog\FactSet;

use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\CombatLog\SpellProperty;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCategory;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcEventRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcSpellRepositoryInterface;
use App\Repositories\Interfaces\Spell\SpellDungeonRepositoryInterface;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Service\CombatLog\CombatLogActivityEventServiceInterface;
use App\Service\CombatLog\DataExtractors\ImmunityBypasses\ImmunityBypass;
use App\Service\CombatLog\DataExtractors\ImmunityBypasses\ImmunityBypassFacts;
use App\Service\CombatLog\DataExtractors\Logging\ImmunityBypassDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\SpellPropertyObservationBuffer;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Applies the ImmunityBypass facts of one combat log file: queues every bypass as a property observation on the shared
 * buffer and, once the buffer wrote them, so the staleness sweep never sees a property without its observation:
 *
 * 1. sets the bypass bit on every spell the database has, as a conditional update that decides whether the bypass is
 *    news, and writes the audit event for it;
 * 2. assigns every uncategorised bypassing spell to the NPC that cast it, and to its dungeon.
 */
class ImmunityBypassFactsPersister
{
    public function __construct(
        private readonly ImmunityBypassDataExtractorLoggingInterface $log,
        private readonly CombatLogActivityEventServiceInterface      $activityEventService,
        private readonly SpellRepositoryInterface                    $spellRepository,
        private readonly SpellDungeonRepositoryInterface             $spellDungeonRepository,
        private readonly NpcRepositoryInterface                      $npcRepository,
        private readonly NpcSpellRepositoryInterface                 $npcSpellRepository,
        private readonly CombatLogNpcEventRepositoryInterface        $combatLogNpcEventRepository,
    ) {
    }

    public function persist(
        ImmunityBypassFacts            $facts,
        ExtractedDataResult            $result,
        string                         $combatLogFilePath,
        SpellPropertyObservationBuffer $observationBuffer,
    ): void {
        if ($facts->bypasses === []) {
            return;
        }

        $observations = array_map(static fn(ImmunityBypass $bypass) => [
            'spell_id'   => $bypass->spellId,
            'property'   => SpellProperty::from($bypass->property),
            'npc_id'     => $bypass->npcId,
            'dungeon_id' => $bypass->dungeonId,
        ], $facts->bypasses);

        foreach ($observations as $observation) {
            $observationBuffer->queue($observation['spell_id'], $observation['property'], $combatLogFilePath);
        }

        $observationBuffer->afterFlush(fn(Carbon $observedOn) => $this->applyBypassObservations($result, $observations, $combatLogFilePath, $observedOn));
    }

    /**
     * @param list<array{spell_id: int, property: SpellProperty, npc_id: int, dungeon_id: int}> $observations
     */
    private function applyBypassObservations(ExtractedDataResult $result, array $observations, string $combatLogFilePath, Carbon $observedOn): void
    {
        $spells = $this->spellRepository->findAllById(collect($observations)->pluck('spell_id')->unique()->values());

        $npcs = $this->loadNpcsWithSpells(array_column($observations, 'npc_id'));

        foreach ($observations as $observation) {
            $this->log->afterExtractDetectedImmunityBypass($observation['spell_id'], $observation['property']->value, $observation['npc_id'], $observation['dungeon_id']);
            $this->applyBypassToSpell($result, $spells, $observation['spell_id'], $observation['property'], $combatLogFilePath, $observedOn);
            $this->assignSpellToNpc($result, $spells, $npcs, $observation, $combatLogFilePath);
        }
    }

    /**
     * @param Collection<int, Spell> $spells
     */
    private function applyBypassToSpell(
        ExtractedDataResult $result,
        Collection          $spells,
        int                 $spellId,
        SpellProperty       $property,
        string              $combatLogFilePath,
        Carbon              $observedOn,
    ): void {
        /** @var Spell|null $spell */
        $spell = $spells->get($spellId);
        if ($spell === null) {
            // The observation is kept regardless - the spell may be created by a later combat log
            $this->log->afterExtractSpellNotFound($spellId, $property->value);

            return;
        }

        // The write itself decides whether this bypass is news - a check against the in-memory catalog may
        // predate another worker's write by up to the catalog TTL and re-emit an event that already exists
        if (!$spell->recordCombatLogProperty($property)) {
            $this->log->afterExtractBypassAlreadyKnown($spellId, $property->value);

            return;
        }

        $this->activityEventService->recordSpellPropertyAdded($spellId, $property, $combatLogFilePath, $result->getGameVersionId(), $observedOn);

        $result->addedSpellImmunityBypass();
    }

    /**
     * A detected bypass is proof the NPC casts this spell. Mirrors SpellCounterDataExtractor's assignment: cast-only
     * and nil-destination spells never pass SpellData's assignment gate, so without this the bypassing spell would be
     * invisible on the NPC's compendium page.
     *
     * @param Collection<int, Spell>                                                      $spells
     * @param Collection<int, Npc>                                                        $npcs
     * @param array{spell_id: int, property: SpellProperty, npc_id: int, dungeon_id: int} $observation
     */
    private function assignSpellToNpc(ExtractedDataResult $result, Collection $spells, Collection $npcs, array $observation, string $combatLogFilePath): void
    {
        $npcId = $observation['npc_id'];

        /** @var Spell|null $spell */
        $spell = $spells->get($observation['spell_id']);

        // Same gate as SpellData's NPC spell assignment: a categorized player spell must never be assigned to an NPC,
        // but a null category is allowed - spells first created from a combat log carry no category until Wowhead is
        // fetched
        if ($spell === null ||
            ($spell->category !== null && $spell->category !== SpellCategory::Unknown->translationKey())) {
            return;
        }

        /** @var Npc|null $npc */
        $npc = $npcs->get($npcId);
        if ($npc === null) {
            return;
        }

        $spellId = $observation['spell_id'];
        if ($npc->npcSpells->filter(fn(NpcSpell $npcSpell) => $npcSpell->spell_id === $spellId)->isNotEmpty()) {
            return;
        }

        // The unique index makes a concurrent worker's insert of the same pair a no-op
        $inserted = $this->npcSpellRepository->insertOrIgnore([
            ['npc_id' => $npcId, 'spell_id' => $spellId],
        ]);

        // Kept on the loaded NPC so a second observation of the same spell (another property) sees the row
        $npc->npcSpells->push(new NpcSpell([
            'npc_id'   => $npcId,
            'spell_id' => $spellId,
        ]));

        // insertOrIgnore (not exists()+create()) so a concurrent extraction job racing this same
        // pair cannot create a duplicate row - the unique index makes the second insert a no-op
        $this->spellDungeonRepository->insertOrIgnoreLink($spellId, $observation['dungeon_id']);

        if ($inserted === 0) {
            return;
        }

        $this->combatLogNpcEventRepository->create([
            'npc_id'          => $npcId,
            'event_type'      => CombatLogNpcEventType::SpellAssigned,
            'model_class'     => Spell::class,
            'model_id'        => $spellId,
            'combat_log_path' => $combatLogFilePath,
            'game_version_id' => $result->getGameVersionId(),
        ]);

        $result->createdNpcSpell();
        $this->log->afterExtractAssignedBypassingSpellToNpc($npcId, $spellId);
    }

    /**
     * Every NPC the observations name, loaded in one query.
     *
     * @param  list<int>            $npcIds
     * @return Collection<int, Npc>
     */
    private function loadNpcsWithSpells(array $npcIds): Collection
    {
        $npcIds = array_values(array_unique(array_filter($npcIds)));
        if (empty($npcIds)) {
            return collect();
        }

        return $this->npcRepository->findAllByIdWithNpcSpells($npcIds);
    }
}
