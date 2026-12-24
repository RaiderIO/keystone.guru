<?php

namespace App\Service\CombatLog\FactSet;

use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\CombatLog\CombatLogSpellEventType;
use App\Models\CombatLog\SpellProperty;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCategory;
use App\Models\Spell\SpellDispelType;
use App\Models\Spell\SpellDungeon;
use App\Repositories\Swoole\Interfaces\SpellRepositorySwooleInterface;
use App\Service\CombatLog\CombatLogActivityEventServiceInterface;
use App\Service\CombatLog\DataExtractors\Logging\SpellDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\SpellData\NpcSpellCandidate;
use App\Service\CombatLog\DataExtractors\SpellData\SpellDataFacts;
use App\Service\CombatLog\DataExtractors\SpellData\SpellDungeonCandidate;
use App\Service\CombatLog\DataExtractors\SpellData\SpellPropertySighting;
use App\Service\CombatLog\DataExtractors\SpellData\SpellSighting;
use App\Service\CombatLog\DataExtractors\SpellPropertyObservationBuffer;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Applies the SpellData facts of one combat log file, deciding from what the database holds now:
 *
 * 1. creates the spells it lacks, then records the first school of every spell still without one, as a
 *    conditional update so a school another worker recorded in between stays, then writes the SpellCreated events;
 * 2. assigns the uncategorised spells to their dungeons;
 * 3. assigns the uncategorised spells to the NPCs that cast them, so the NPCs this file created must exist;
 * 4. queues the property observations on the shared buffer, and applies the properties once it wrote them.
 *
 * The spells steps 1 and 2 wrote are re-read into the process's spell catalog.
 *
 * A spell created from a combat log has no category, so steps 2 and 3 never assign one this file created.
 */
class SpellDataFactsPersister
{
    public function __construct(
        private readonly SpellDataExtractorLoggingInterface     $log,
        private readonly CombatLogActivityEventServiceInterface $activityEventService,
        private readonly SpellRepositorySwooleInterface         $spellRepository,
    ) {
    }

    public function persist(
        SpellDataFacts                 $facts,
        ExtractedDataResult            $result,
        string                         $combatLogFilePath,
        SpellPropertyObservationBuffer $observationBuffer,
    ): void {
        $writtenSpellIds = $this->persistSpells($facts, $result, $combatLogFilePath);

        $categoriesBySpellId = $this->loadCategories($facts);
        $writtenSpellIds     = [...$writtenSpellIds, ...$this->persistSpellDungeons($facts, $result, $categoriesBySpellId)];
        $this->spellRepository->refreshCatalogSpells(collect($writtenSpellIds)->unique()->values());

        $this->persistNpcSpells($facts, $result, $combatLogFilePath, $categoriesBySpellId);
        $this->queuePropertyObservations($facts, $result, $combatLogFilePath, $observationBuffer);
    }

    /**
     * @return list<int> the spells it created or repaired
     */
    private function persistSpells(SpellDataFacts $facts, ExtractedDataResult $result, string $combatLogFilePath): array
    {
        if ($facts->spells === []) {
            return [];
        }

        /** @var array<int, int> $schoolsMasksBySpellId */
        $schoolsMasksBySpellId = Spell::query()
            ->toBase()
            ->whereIn('id', array_map(static fn(SpellSighting $spell) => $spell->spellId, $facts->spells))
            ->pluck('schools_mask', 'id')
            ->map(static fn($schoolsMask) => (int)$schoolsMask)
            ->all();

        $createdSpellIds = [];
        foreach ($facts->spells as $spell) {
            if (array_key_exists($spell->spellId, $schoolsMasksBySpellId)) {
                continue;
            }

            $created = $this->createSpell($result, $spell->spellId, $spell->name, $spell->schoolsMask);
            if ($created === null) {
                continue;
            }

            $schoolsMasksBySpellId[$spell->spellId] = $created['schools_mask'];
            if ($created['created']) {
                $createdSpellIds[] = $spell->spellId;
            }
        }

        // A school recorded on a spell this file created is audited before its creation, like every other repair
        $repairedSpellIds = [];
        foreach ($facts->schoolsMaskRepairs as $repair) {
            if (($schoolsMasksBySpellId[$repair->spellId] ?? null) !== 0) {
                continue;
            }

            if ($this->repairMissingSchoolsMask($result, $repair->spellId, $repair->schoolsMask, $combatLogFilePath)) {
                $repairedSpellIds[] = $repair->spellId;
            }
        }

        foreach ($createdSpellIds as $spellId) {
            CombatLogSpellEvent::create([
                'spell_id'        => $spellId,
                'event_type'      => CombatLogSpellEventType::SpellCreated,
                'property'        => null,
                'combat_log_path' => $combatLogFilePath,
                'game_version_id' => $result->getGameVersionId(),
            ]);
        }

        return [...$createdSpellIds, ...$repairedSpellIds];
    }

    /**
     * @return array{created: bool, schools_mask: int}|null whether this call created the spell, and its school in the
     *                                                      database; null when another worker's row is gone again
     */
    private function createSpell(ExtractedDataResult $result, int $spellId, string $name, int $schoolsMask): ?array
    {
        try {
            Spell::create([
                'id'           => $spellId,
                'dispel_type'  => SpellDispelType::Unknown->translationKey(),
                'icon_name'    => '',
                'name'         => $name,
                'schools_mask' => $schoolsMask,
                'aura'         => false,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Another worker created the spell between the existence check and this insert
            $existingSchoolsMask = Spell::query()->whereKey($spellId)->value('schools_mask');
            if ($existingSchoolsMask === null) {
                $this->log->createSpellLostRaceSpellVanished($spellId);

                return null;
            }

            $this->log->createSpellLostRaceFoundExistingSpell($spellId);

            return ['created' => false, 'schools_mask' => (int)$existingSchoolsMask];
        }

        $result->createdSpell();
        $this->log->createMissingSpellCreatedSpell($name, $spellId);

        return ['created' => true, 'schools_mask' => $schoolsMask];
    }

    /**
     * Older spells created from a combat log have schools_mask 0; their real school can only come from a
     * log that names them again. The event carries the file's final game version, where the per-line extractor writes
     * the one current at that line; they differ only for a key-less log that zones between game versions.
     */
    private function repairMissingSchoolsMask(ExtractedDataResult $result, int $spellId, int $schoolsMask, string $combatLogFilePath): bool
    {
        $updated = Spell::query()
            ->whereKey($spellId)
            ->where('schools_mask', 0)
            ->update(['schools_mask' => $schoolsMask]);
        if ($updated === 0) {
            return false;
        }

        CombatLogSpellEvent::create([
            'spell_id'        => $spellId,
            'event_type'      => CombatLogSpellEventType::SchoolRecorded,
            'property'        => null,
            'combat_log_path' => $combatLogFilePath,
            'game_version_id' => $result->getGameVersionId(),
        ]);

        $result->updatedSpell();
        $this->log->ensureSpellExistsRepairedSchoolsMask($spellId, $schoolsMask);

        return true;
    }

    /**
     * @return array<int, string|null> spell id => category, for every candidate spell the database has
     */
    private function loadCategories(SpellDataFacts $facts): array
    {
        $spellIds = array_values(array_unique([
            ...array_map(static fn(SpellDungeonCandidate $candidate) => $candidate->spellId, $facts->spellDungeonCandidates),
            ...array_map(static fn(NpcSpellCandidate $candidate) => $candidate->spellId, $facts->npcSpellCandidates),
        ]));
        if ($spellIds === []) {
            return [];
        }

        /** @var array<int, string|null> */
        return Spell::query()
            ->toBase()
            ->whereIn('id', $spellIds)
            ->pluck('category', 'id')
            ->all();
    }

    /**
     * @param  array<int, string|null> $categoriesBySpellId
     * @return list<int>               the spells it assigned a dungeon
     */
    private function persistSpellDungeons(SpellDataFacts $facts, ExtractedDataResult $result, array $categoriesBySpellId): array
    {
        $candidates = array_values(array_filter(
            $facts->spellDungeonCandidates,
            static fn(SpellDungeonCandidate $candidate) => self::isAssignable($categoriesBySpellId, $candidate->spellId),
        ));
        if ($candidates === []) {
            return [];
        }

        $assigned = SpellDungeon::query()
            ->toBase()
            ->whereIn('spell_id', array_values(array_unique(array_map(static fn(SpellDungeonCandidate $candidate) => $candidate->spellId, $candidates))))
            ->get(['spell_id', 'dungeon_id'])
            ->mapWithKeys(static fn(object $row) => [sprintf('%d-%d', $row->spell_id, $row->dungeon_id) => true]);

        $assignedSpellIds = [];
        foreach ($candidates as $candidate) {
            if ($assigned->has(sprintf('%d-%d', $candidate->spellId, $candidate->dungeonId))) {
                continue;
            }

            // The unique index makes a concurrent worker's insert of the same pair a no-op
            $inserted = SpellDungeon::query()->insertOrIgnore([
                'spell_id'   => $candidate->spellId,
                'dungeon_id' => $candidate->dungeonId,
            ]);

            if ($inserted > 0) {
                $assignedSpellIds[] = $candidate->spellId;
                $result->createdSpellDungeon();
                $this->log->assignDungeonToSpellAssignedDungeonToSpell($candidate->spellId, $candidate->dungeonId);
            }
        }

        return $assignedSpellIds;
    }

    /**
     * @param array<int, string|null> $categoriesBySpellId
     */
    private function persistNpcSpells(SpellDataFacts $facts, ExtractedDataResult $result, string $combatLogFilePath, array $categoriesBySpellId): void
    {
        $candidates = array_values(array_filter(
            $facts->npcSpellCandidates,
            static fn(NpcSpellCandidate $candidate) => self::isAssignable($categoriesBySpellId, $candidate->spellId),
        ));
        if ($candidates === []) {
            return;
        }

        /** @var Collection<int, Npc> $npcs */
        $npcs = Npc::with('npcSpells')
            ->whereIn('id', array_values(array_unique(array_map(static fn(NpcSpellCandidate $candidate) => $candidate->npcId, $candidates))))
            ->get()
            ->keyBy('id');

        foreach ($candidates as $candidate) {
            $npc = $npcs->get($candidate->npcId);
            if ($npc === null) {
                $this->log->extractDataSpellNpcNull($candidate->npcId);

                continue;
            }

            if ($npc->npcSpells->contains('spell_id', $candidate->spellId)) {
                continue;
            }

            // The unique index makes a concurrent worker's insert of the same pair a no-op
            $inserted = NpcSpell::query()->insertOrIgnore([
                'npc_id'   => $candidate->npcId,
                'spell_id' => $candidate->spellId,
            ]);

            // The unique index makes a concurrent worker's insert of the same pair a no-op
            SpellDungeon::query()->insertOrIgnore([
                'spell_id'   => $candidate->spellId,
                'dungeon_id' => $candidate->dungeonId,
            ]);

            if ($inserted === 0) {
                continue;
            }

            $this->log->extractDataAssignedSpellToNpc($candidate->npcId, $candidate->spellId, $candidate->dungeonId);

            CombatLogNpcEvent::create([
                'npc_id'          => $candidate->npcId,
                'event_type'      => CombatLogNpcEventType::SpellAssigned,
                'model_class'     => Spell::class,
                'model_id'        => $candidate->spellId,
                'combat_log_path' => $combatLogFilePath,
                'game_version_id' => $result->getGameVersionId(),
            ]);

            $result->createdNpcSpell();
        }
    }

    private function queuePropertyObservations(
        SpellDataFacts                 $facts,
        ExtractedDataResult            $result,
        string                         $combatLogFilePath,
        SpellPropertyObservationBuffer $observationBuffer,
    ): void {
        if ($facts->spellProperties === []) {
            return;
        }

        $observations = array_map(static fn(SpellPropertySighting $row) => [
            'spell_id' => $row->spellId,
            'property' => SpellProperty::from($row->property),
        ], $facts->spellProperties);

        foreach ($observations as $observation) {
            $observationBuffer->queue($observation['spell_id'], $observation['property'], $combatLogFilePath);
        }

        $observationBuffer->afterFlush(fn(Carbon $observedOn) => $this->applyPropertyObservations($result, $observations, $combatLogFilePath, $observedOn));
    }

    /**
     * Runs once the observations are written, so the staleness sweep never sees a property without its observation.
     * The conditional write in {@see Spell::recordCombatLogProperty()} decides whether this is a new fact.
     *
     * @param list<array{spell_id: int, property: SpellProperty}> $observations
     */
    private function applyPropertyObservations(ExtractedDataResult $result, array $observations, string $combatLogFilePath, Carbon $observedOn): void
    {
        foreach ($this->withoutAlreadyRecordedProperties($observations) as $observation) {
            $spell     = new Spell();
            $spell->id = $observation['spell_id'];
            if (!$spell->recordCombatLogProperty($observation['property'])) {
                continue;
            }

            $result->updatedSpell();

            $this->activityEventService->recordSpellPropertyAdded($observation['spell_id'], $observation['property'], $combatLogFilePath, $result->getGameVersionId(), $observedOn);
        }
    }

    /**
     * Drops the observations of spells the database does not have and of properties it already holds, read fresh in
     * one query, so only the candidates for a new fact reach the conditional write.
     *
     * @param  list<array{spell_id: int, property: SpellProperty}> $observations
     * @return list<array{spell_id: int, property: SpellProperty}>
     */
    private function withoutAlreadyRecordedProperties(array $observations): array
    {
        $columns = array_values(array_unique(array_map(static fn(array $observation) => $observation['property']->column(), $observations)));

        $currentRowsBySpellId = Spell::query()
            ->toBase()
            ->whereIn('id', array_values(array_unique(array_column($observations, 'spell_id'))))
            ->get(['id', ...$columns])
            ->keyBy('id');

        return array_values(array_filter($observations, static function (array $observation) use ($currentRowsBySpellId): bool {
            $currentRow = $currentRowsBySpellId->get($observation['spell_id']);
            if ($currentRow === null) {
                return false;
            }

            $currentValue = $currentRow->{$observation['property']->column()};
            $bit          = $observation['property']->maskBit();

            return $bit === null
                ? !(bool)$currentValue
                : ((int)$currentValue & $bit) === 0;
        }));
    }

    /**
     * Only spells without a known category are proof an NPC casts them; a player class spell is not.
     *
     * @param array<int, string|null> $categoriesBySpellId
     */
    private static function isAssignable(array $categoriesBySpellId, int $spellId): bool
    {
        return ($categoriesBySpellId[$spellId] ?? null) === SpellCategory::Unknown->translationKey();
    }
}
