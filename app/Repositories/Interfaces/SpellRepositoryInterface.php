<?php

namespace App\Repositories\Interfaces;

use App\Models\CombatLog\SpellProperty;
use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCooldownSource;
use App\Repositories\BaseRepositoryInterface;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Collection;
use stdClass;

/**
 * @method Spell                  create(array<string, mixed> $attributes)
 * @method Spell|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method Spell                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method Spell                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                   save(Spell $model)
 * @method bool                   update(Spell $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                   delete(Spell $model)
 * @method Collection<int, Spell> all()
 * @method bool                   exists(array<string, mixed> $columns)
 */
interface SpellRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * @return int[]
     */
    public function getMissingSpellIds(): array;

    /**
     * @param  Collection<int, int>   $spellIds
     * @return Collection<int, Spell>
     */
    public function findAllById(Collection $spellIds): Collection;

    /**
     * Read without hydrating models: the combat log ingest asks for it once per file.
     *
     * @param  array<int, int> $spellIds
     * @return array<int, int> The schools masks, keyed by spell id
     */
    public function getSchoolsMasksById(array $spellIds): array;

    /**
     * @return int|null Null when the spell does not exist
     */
    public function findSchoolsMask(int $spellId): ?int;

    /**
     * Sets the schools mask of a spell that has none yet; a mask that is already there stays.
     *
     * @return int The number of spells updated
     */
    public function setMissingSchoolsMask(int $spellId, int $schoolsMask): int;

    /**
     * Read without hydrating models: the combat log ingest asks for it once per file.
     *
     * @param  array<int, int>         $spellIds
     * @return array<int, string|null> The categories, keyed by spell id
     */
    public function getCategoriesById(array $spellIds): array;

    /**
     * The id and the given columns of the spells as plain rows, without casts.
     *
     * @param  array<int, int>           $spellIds
     * @param  array<int, string>        $columns
     * @return Collection<int, stdClass> keyed by spell id
     */
    public function getRowsById(array $spellIds, array $columns): Collection;

    /**
     * The same spells, with the relations their hover tooltip reads - the counterpart of
     * NpcRepositoryInterface::findAllByIdWithTooltipRelations(). Kept apart from findAllById() because
     * its other callers render no tooltip and would pay for the relation for nothing.
     *
     * @param  Collection<int, int>|Collection<int, Spell> $spellIds
     * @return Collection<int, Spell>
     */
    public function findAllByIdWithTooltipRelations(Collection $spellIds): Collection;

    /**
     * The spells with a description, with only the columns that say what its damage numbers are.
     *
     * @param  array<int, int>|null   $spellIds only these spells
     * @return Collection<int, Spell>
     */
    public function getForDamageCalibration(?array $spellIds = null): Collection;

    /**
     * @param float|null $healingMultiplier only when the healing and absorbs scale differently from the damage
     */
    public function updateDamageMultiplier(int $spellId, float $damageMultiplier, ?float $healingMultiplier = null): void;

    /**
     * The spells of a game version, with only the columns the description import reads.
     *
     * @return Collection<int, Spell>
     */
    public function getForDescriptionImport(int $gameVersionId): Collection;

    /**
     * @param array<int, array<string, mixed>>|null $descriptionValues
     */
    public function updateDescription(int $spellId, ?string $descriptionTemplate, ?string $descriptionFormat, ?array $descriptionValues): void;

    /**
     * Flags those of the given spells that belong to the game version and are not flagged yet.
     *
     * @param  array<int, int> $spellIds
     * @return int             The number of spells flagged
     */
    public function flagPvpTalents(int $gameVersionId, array $spellIds): int;

    /**
     * Takes the flag away from every flagged spell of the game version, except the given ones. Without any given
     * spell it changes nothing.
     *
     * @param  array<int, int> $spellIds
     * @return int             The number of spells unflagged
     */
    public function unflagPvpTalentsExcept(int $gameVersionId, array $spellIds): int;

    /**
     * The spells of a game version, with only the columns the cooldown import reads.
     *
     * @return Collection<int, Spell>
     */
    public function getForCooldownImport(int $gameVersionId): Collection;

    public function updateCooldown(int $spellId, int $cooldownMs, ?int $charges, ?int $chargeCooldownMs, SpellCooldownSource $cooldownSource): void;

    /**
     * The spells of a game version, with only the columns a tuning snapshot holds.
     *
     * @return Collection<int, Spell>
     */
    public function getForTuningSnapshot(int $gameVersionId): Collection;

    /**
     * @param  Collection<int, int>    $spellIds
     * @return Collection<int, string> The translation keys of the names, keyed by spell id
     */
    public function getNamesById(Collection $spellIds): Collection;

    public function findOrFailWithGameVersion(int $spellId): Spell;

    /**
     * The spells whose data was never fetched, or not after the given moment, with their game version.
     *
     * @return Collection<int, Spell>
     */
    public function getNotFetchedAfter(CarbonInterface $fetchedAt): Collection;

    /**
     * Every spell, a chunk at a time.
     *
     * @param Closure(Collection<int, Spell>): void $callback
     */
    public function chunkAll(int $chunkSize, Closure $callback): void;

    /**
     * @return Collection<int, Spell> keyed by spell ID
     */
    public function getAllWithCharacteristic(): Collection;

    /**
     * @return Collection<int, Spell> all spells with their spellDungeons relation loaded, keyed by spell ID
     */
    public function getAllKeyedWithSpellDungeons(): Collection;

    /**
     * The ids of every spell flagged `hidden_on_map`.
     *
     * @return Collection<int, int>
     */
    public function getHiddenOnMapSpellIds(): Collection;

    /**
     * The visible spells that at least one NPC has, without their relations.
     *
     * @return Collection<int, Spell> keyed by spell ID
     */
    public function getVisibleWithNpc(): Collection;

    /**
     * The visible spells of every NPC that has the given spell.
     *
     * @return Collection<int, Spell>
     */
    public function getVisibleOnNpcsOf(Spell $spell): Collection;

    /**
     * The hidden spells that have another one shown instead of them, as npc:hideduplicatespells hid them.
     *
     * @return Collection<int, Spell> keyed by spell ID
     */
    public function getHiddenAsDuplicate(): Collection;

    /**
     * Hides each spell as a duplicate of the spell it is keyed to, except those whose visibility an admin chose.
     *
     * @param  array<int, int> $keptIdByHiddenId
     * @return int             The number of spells hidden
     */
    public function hideAsDuplicate(array $keptIdByHiddenId): int;

    /**
     * Takes a row lock on the spells until the surrounding transaction ends, in id order so that two callers cannot
     * deadlock each other.
     *
     * @param Collection<int, int> $spellIds
     */
    public function lockForUpdate(Collection $spellIds): void;

    /**
     * Shows or hides the spells and records that an admin chose it.
     *
     * @param Collection<int, int> $spellIds
     */
    public function setVisibilityByAdmin(Collection $spellIds, bool $hiddenOnMap): void;

    /**
     * The non-PVP spells of the given category that carry a characteristic, with the relations the class
     * compendium renders. Restricted to the mapping version's game version when one is given.
     *
     * @return Collection<int, Spell>
     */
    public function getCharacteristicSpellsForCategory(string $category, ?MappingVersion $mappingVersion): Collection;

    /**
     * The visible spells whose counters mask contains the given bit and that were observed in the dungeon.
     * Restricted to the mapping version's game version when one is given.
     *
     * @return Collection<int, Spell>
     */
    public function getVisibleSpellsByCounterBitForDungeon(int $counterBit, Dungeon $dungeon, ?MappingVersion $mappingVersion): Collection;

    /**
     * The number of spells observed in any of the dungeons that have the property set.
     *
     * @param Collection<int, int> $dungeonIds
     */
    public function countWithPropertyInDungeons(SpellProperty $property, Collection $dungeonIds): int;

    /**
     * Walks the spells observed in any of the dungeons that have the property set, by id.
     *
     * @param Collection<int, int>                  $dungeonIds
     * @param Closure(Collection<int, Spell>): void $callback
     */
    public function chunkWithPropertyInDungeons(SpellProperty $property, Collection $dungeonIds, int $chunkSize, Closure $callback): void;

    /**
     * The visible spells that were observed being reflected in the dungeon. Restricted to the mapping
     * version's game version when one is given.
     *
     * @return Collection<int, Spell>
     */
    public function getVisibleReflectedSpellsForDungeon(Dungeon $dungeon, ?MappingVersion $mappingVersion): Collection;

    /**
     * Every spell with its game version, keyed by spell ID, optionally limited to the spells seen in a dungeon.
     *
     * @return Collection<int, Spell>
     */
    public function getAllWithGameVersionKeyedById(?Dungeon $dungeon = null): Collection;

    /**
     * The spells of a category, ordered by name. With a specialization, only the spells it can cast and the spells
     * whose specializations are unknown.
     *
     * @param  array<int, string>     $relations
     * @return Collection<int, Spell>
     */
    public function getByCategory(
        string $category,
        bool   $includePvpTalents,
        array  $relations,
        ?int   $characterClassSpecializationId = null,
    ): Collection;

    /**
     * The spells a pull can have, ordered by category.
     *
     * @return Collection<int, Spell>
     */
    public function getSelectable(): Collection;

    /**
     * Those of the given ids that belong to a spell a pull can have.
     *
     * @param  array<int, int>      $spellIds
     * @return Collection<int, int>
     */
    public function getSelectableIds(array $spellIds): Collection;
}
