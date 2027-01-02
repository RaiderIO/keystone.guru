<?php

namespace App\Service\CombatLog\FactSet;

use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\CombatLog\SpellProperty;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCategory;
use App\Models\Spell\SpellDispelType;
use App\Models\Spell\SpellMechanic;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcEventRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcSpellRepositoryInterface;
use App\Repositories\Interfaces\Spell\SpellDungeonRepositoryInterface;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Service\CombatLog\CombatLogActivityEventServiceInterface;
use App\Service\CombatLog\DataExtractors\Logging\SpellCounterDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\SpellCounter\AbandonedCastCandidate;
use App\Service\CombatLog\DataExtractors\SpellCounter\LaterCounterCandidate;
use App\Service\CombatLog\DataExtractors\SpellCounter\RemovalCandidate;
use App\Service\CombatLog\DataExtractors\SpellCounter\SpellCounterFacts;
use App\Service\CombatLog\DataExtractors\SpellCounter\SpellCounterFactsCollector;
use App\Service\CombatLog\DataExtractors\SpellCounters\SpellCounterDefinitionInterface;
use App\Service\CombatLog\DataExtractors\SpellCounters\SpellCounterDefinitions;
use App\Service\CombatLog\DataExtractors\SpellPropertyObservationBuffer;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Str;

/**
 * Applies the SpellCounter facts of one combat log file. First it decides which candidates are counters, from the spell
 * catalog as the database has it now: a removed debuff that ran its natural duration is none, a dispel type the
 * counter cannot strip rules that counter out, and a loss-of-control debuff on a caster explains its abandoned cast.
 * The first counter per (spell, property) keeps its NPC and dungeon. Then it queues an observation per counter on the
 * shared buffer and,
 * once the buffer wrote them, sets the counter bit on every spell the database has (the conditional write decides
 * whether it is news, and only news gets an activity event), then assigns the countered spell to the NPC that cast
 * it, when the spell has no category or an unknown one.
 */
class SpellCounterFactsPersister
{
    /**
     * Debuff mechanics that plausibly explain an NPC abandoning a cast (loss of control). Damage and utility debuffs
     * (bleeds, Judgment, Consecration, ...) land on trash NPCs near-constantly mid-combat and must not veto signature
     * C, or it would never fire in practice.
     *
     * @var list<SpellMechanic>
     */
    public const array CAST_DISTURBING_MECHANICS = [
        SpellMechanic::Asleep,
        SpellMechanic::Banished,
        SpellMechanic::Charmed,
        SpellMechanic::Disoriented,
        SpellMechanic::Fleeing,
        SpellMechanic::Frozen,
        SpellMechanic::Gripped,
        SpellMechanic::Horrified,
        SpellMechanic::Incapacitated,
        SpellMechanic::Interrupted,
        SpellMechanic::Polymorphed,
        SpellMechanic::Sapped,
        SpellMechanic::Shackled,
        SpellMechanic::Silenced,
        SpellMechanic::Stunned,
        SpellMechanic::Turned,
    ];

    public function __construct(
        private readonly SpellCounterDataExtractorLoggingInterface $log,
        private readonly CombatLogActivityEventServiceInterface    $activityEventService,
        private readonly SpellRepositoryInterface                  $spellRepository,
        private readonly SpellDungeonRepositoryInterface           $spellDungeonRepository,
        private readonly NpcRepositoryInterface                    $npcRepository,
        private readonly NpcSpellRepositoryInterface               $npcSpellRepository,
        private readonly CombatLogNpcEventRepositoryInterface      $combatLogNpcEventRepository,
    ) {
    }

    public function persist(
        SpellCounterFacts              $facts,
        ExtractedDataResult            $result,
        string                         $combatLogFilePath,
        SpellPropertyObservationBuffer $observationBuffer,
    ): void {
        $observations = $this->resolveCounters($facts);
        if ($observations === []) {
            return;
        }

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
        $spells = $this->spellRepository->findAllById(collect($observations)->pluck('spell_id')->unique()->values());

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

        $this->activityEventService->recordSpellPropertyAdded($spellId, $property, $combatLogPath, $result->getGameVersionId(), $observedOn);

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

        // The unique index makes a concurrent worker's insert of the same pair a no-op
        $inserted = $this->npcSpellRepository->insertOrIgnore([
            ['npc_id' => $npcId, 'spell_id' => $spellId],
        ]);

        // Kept on the loaded NPC so a second observation of the same spell (another property) sees the row
        $npc->npcSpells->push(new NpcSpell([
            'npc_id'   => $npcId,
            'spell_id' => $spellId,
        ]));

        // The unique index makes a concurrent worker's insert of the same pair a no-op
        $this->spellDungeonRepository->insertOrIgnoreLink($spellId, $observation['dungeon_id']);

        if ($inserted === 0) {
            return;
        }

        $this->combatLogNpcEventRepository->create([
            'npc_id'          => $npcId,
            'event_type'      => CombatLogNpcEventType::SpellAssigned,
            'model_class'     => Spell::class,
            'model_id'        => $spellId,
            'combat_log_path' => $combatLogPath,
            'game_version_id' => $result->getGameVersionId(),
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

        return $this->npcRepository->findAllByIdWithNpcSpells($npcIds);
    }

    /**
     * The counters among the candidates, the way the per-line extractor decided them as it read the lines.
     *
     * @return list<array{spell_id: int, property: SpellProperty, npc_id: int|null, dungeon_id: int}>
     */
    private function resolveCounters(SpellCounterFacts $facts): array
    {
        $spellIds = [];
        foreach ($facts->candidates as $candidate) {
            if ($candidate instanceof RemovalCandidate) {
                $spellIds[] = $candidate->removedSpellId;
            } elseif ($candidate instanceof AbandonedCastCandidate) {
                array_push($spellIds, ...$candidate->debuffSpellIds);
            }
        }

        $columnsBySpellId = $spellIds === [] ? collect() : $this->spellRepository->getRowsById(
            array_values(array_unique($spellIds)),
            ['duration', 'mechanic', 'dispel_type'],
        );

        $definitionsByProperty = SpellCounterDefinitions::all()
            ->keyBy(static fn(SpellCounterDefinitionInterface $definition) => $definition->getProperty()->value);

        $counters = [];
        $record   = function (int $spellId, string $property, ?int $npcId, int $dungeonId, string $signature) use (&$counters): void {
            $key = sprintf('%d-%s', $spellId, $property);
            if (isset($counters[$key])) {
                $this->log->extractDataCounterAlreadyQueued($spellId, $property);

                return;
            }

            $counters[$key] = [
                'spell_id'   => $spellId,
                'property'   => SpellProperty::from($property),
                'npc_id'     => $npcId,
                'dungeon_id' => $dungeonId,
            ];
            $this->log->extractDataDetectedSpellCounter($signature, $spellId, $property);
        };
        $isStrippable = function (string $property, int $removedSpellId) use ($definitionsByProperty, $columnsBySpellId): bool {
            /** @var SpellCounterDefinitionInterface $definition */
            $definition   = $definitionsByProperty->get($property);
            $unstrippable = array_map(strval(...), $definition->getUnstrippableDebuffDispelTypes());
            $dispelType   = $columnsBySpellId->get($removedSpellId)?->dispel_type;
            if ($unstrippable === [] || !is_string($dispelType)) {
                return true;
            }

            // Rows predating the translation-key migration still hold the bare value, so compare on that
            $dispelType = Str::after($dispelType, SpellDispelType::TRANSLATION_KEY_PREFIX);
            if (!in_array($dispelType, $unstrippable, true)) {
                return true;
            }

            $this->log->extractDataDebuffNotStrippableByCounter($removedSpellId, $property, $dispelType);

            return false;
        };

        $castDisturbingMechanics = array_map(static fn(SpellMechanic $mechanic) => $mechanic->translationKey(), self::CAST_DISTURBING_MECHANICS);

        /** @var array<int, int> $waitingRemovals candidate index => its log time, for the removals no counter explained yet */
        $waitingRemovals = [];
        foreach ($facts->candidates as $index => $candidate) {
            if ($candidate instanceof RemovalCandidate) {
                // The duration is that of the debuff that was actually removed, not of the cast it is attributed to
                $duration = $columnsBySpellId->get($candidate->removedSpellId)?->duration;
                $duration = $duration === null ? null : (int)$duration;
                if ($duration !== null && $duration > 0 && $candidate->lifetimeMs >= $duration - SpellCounterFactsCollector::EPSILON_MS) {
                    $this->log->extractDataDebuffExpiredNaturally($candidate->removedSpellId, $candidate->lifetimeMs, $duration);

                    continue;
                }

                foreach ($candidate->properties as $property) {
                    if ($isStrippable($property, $candidate->removedSpellId)) {
                        if (!$candidate->blocked) {
                            $record($candidate->attributedSpellId, $property, $candidate->npcId, $candidate->dungeonId, $candidate->signature);
                        }

                        continue 2;
                    }
                }

                // No counter cast yet - it may still arrive within EPSILON_MS
                $waitingRemovals[$index] = $candidate->ts;
                $waitingRemovals         = array_filter($waitingRemovals, static fn(int $ts) => $candidate->ts - $ts <= SpellCounterFactsCollector::EPSILON_MS);
            } elseif ($candidate instanceof LaterCounterCandidate) {
                /** @var RemovalCandidate $removal */
                $removal = $facts->candidates[$candidate->removal];
                if (!isset($waitingRemovals[$candidate->removal]) || !$isStrippable($candidate->property, $removal->removedSpellId)) {
                    continue;
                }

                if (!$removal->blocked) {
                    $record($removal->attributedSpellId, $candidate->property, $removal->npcId, $candidate->dungeonId, $removal->signature);
                }
            } elseif ($candidate instanceof AbandonedCastCandidate) {
                foreach ($candidate->debuffSpellIds as $debuffSpellId) {
                    if (in_array($columnsBySpellId->get($debuffSpellId)?->mechanic, $castDisturbingMechanics, true)) {
                        $this->log->extractDataAbandonedCastWasDisturbed($candidate->npcId, $candidate->spellId);

                        continue 2;
                    }
                }

                $record($candidate->spellId, $candidate->property, $candidate->npcId, $candidate->dungeonId, 'C');
            }
        }

        return array_values($counters);
    }
}
