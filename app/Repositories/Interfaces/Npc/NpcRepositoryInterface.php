<?php

namespace App\Repositories\Interfaces\Npc;

use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Repositories\BaseRepositoryInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * @method Npc                  create(array<string, mixed> $attributes)
 * @method Npc|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method Npc                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method Npc                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                 save(Npc $model)
 * @method bool                 update(Npc $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                 delete(Npc $model)
 * @method Collection<int, Npc> all()
 * @method bool                 exists(array<string, mixed> $columns)
 */
interface NpcRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * @param  Collection<int, int>    $npcIds
     * @return Collection<int, string> The translation keys of the names, keyed by NPC id
     */
    public function getNamesById(Collection $npcIds): Collection;

    /**
     * The id and English name of the NPCs of a dungeon; an NPC without an English translation has no name.
     *
     * @return Collection<int, Npc>
     */
    public function getWithEnglishNameByDungeonId(int $dungeonId): Collection;

    /**
     * Every NPC, a chunk at a time.
     *
     * @param Closure(Collection<int, Npc>): void $callback
     */
    public function chunkAll(int $chunkSize, Closure $callback): void;

    /**
     * Every NPC, or only the given one, a chunk at a time, with its dungeons and the dungeons of its spells.
     *
     * @param Closure(Collection<int, Npc>): void $callback
     */
    public function chunkWithDungeonsAndSpellDungeons(?int $npcId, int $chunkSize, Closure $callback): void;

    /** The SQL expression for a dungeon's name in {@see self::getAdminListBuilder()}, falling back to English. */
    public const string ADMIN_LIST_DUNGEON_NAME_EXPRESSION = "COALESCE(NULLIF(dungeon_translations.translation, ''), dungeon_fallback_translations.translation)";

    /**
     * @return Collection<int, Npc>
     */
    public function getInUseNpcs(MappingVersion $mappingVersion): Collection;

    /**
     * @param  Collection<int, Npc>|null $inUseNpcs
     * @return Collection<int, int>
     */
    public function getInUseNpcIds(MappingVersion $mappingVersion, ?Collection $inUseNpcs = null): Collection;

    /**
     * NPCs keyed by id, with the relations the compendium's NPC link hover tooltips read (#4096) eager-loaded.
     *
     * @param  Collection<int, int> $npcIds
     * @return Collection<int, Npc>
     */
    public function findAllByIdWithTooltipRelations(Collection $npcIds): Collection;

    /**
     * NPCs keyed by id, without any relations.
     *
     * @param  Collection<int, int> $npcIds
     * @return Collection<int, Npc>
     */
    public function findAllById(Collection $npcIds): Collection;

    /**
     * Those of the given ids that an NPC has.
     *
     * @param  array<int, int>      $npcIds
     * @return Collection<int, int>
     */
    public function getExistingIds(array $npcIds): Collection;

    /**
     * NPCs keyed by id, with their npcSpells eager-loaded.
     *
     * @param  array<int, int>      $npcIds
     * @return Collection<int, Npc>
     */
    public function findAllByIdWithNpcSpells(array $npcIds): Collection;

    /**
     * NPCs keyed by id, with their npcCharacteristics eager-loaded.
     *
     * @param  array<int, int>      $npcIds
     * @return Collection<int, Npc>
     */
    public function findAllByIdWithNpcCharacteristics(array $npcIds): Collection;

    /**
     * NPCs keyed by id, with their npcHealths eager-loaded.
     *
     * @param  Collection<int, int> $npcIds
     * @return Collection<int, Npc>
     */
    public function findAllByIdWithNpcHealths(Collection $npcIds): Collection;

    /**
     * NPC id => the id of the encounter it takes part in, for every NPC that has one, in order of NPC id.
     *
     * @return Collection<int, int>
     */
    public function getEncounterIdsByNpcId(): Collection;

    /**
     * One row per NPC for the admin NPC list, with its name and dungeon names in the given locale and its enemy
     * count on each dungeon's latest mapping version.
     *
     * @return Builder<Npc>
     */
    public function getAdminListBuilder(string $locale): Builder;

    /**
     * The NPCs placed in the dungeon (on the mapping version, when given) that have any of the given
     * characteristics, grouped by characteristic id, with the relations the NPC link hover tooltips read.
     *
     * @param  Collection<int, int>                  $characteristicIds
     * @return Collection<int, Collection<int, Npc>>
     */
    public function getNpcsByCharacteristicIdForDungeon(Dungeon $dungeon, ?MappingVersion $mappingVersion, Collection $characteristicIds): Collection;

    /**
     * The NPCs placed in the dungeon (on the mapping version, when given) that cast any of the given
     * spells, grouped by spell id, with the relations the NPC link hover tooltips read.
     *
     * @param  Collection<int, int>                  $spellIds
     * @return Collection<int, Collection<int, Npc>>
     */
    public function getNpcsBySpellIdForDungeon(Dungeon $dungeon, ?MappingVersion $mappingVersion, Collection $spellIds): Collection;

    /**
     * Every NPC that occurs in a dungeon, one row per NPC/dungeon pair with the `dungeon_id` selected, ordered by
     * dungeon id and then English name - for the bolstering whitelist dropdown.
     *
     * @return Collection<int, Npc>
     */
    public function getForBolsteringWhitelistDropdown(): Collection;

    /**
     * A page of the NPCs that have at least one spell, with those spells loaded, optionally limited to a dungeon.
     *
     * @return LengthAwarePaginator<int, Npc>
     */
    public function paginateWithSpells(?Dungeon $dungeon, int $perPage): LengthAwarePaginator;

    /**
     * Every NPC that has no display id yet, with its dungeons.
     *
     * @return Collection<int, Npc>
     */
    public function getWithoutDisplayId(): Collection;

    /**
     * @param array<int, string> $relations
     */
    public function findWithRelations(int $npcId, array $relations): ?Npc;

    /**
     * The NPCs with the given ids, ordered by id.
     *
     * @param  array<int, int>      $npcIds
     * @param  array<int, string>   $relations
     * @return Collection<int, Npc>
     */
    public function getByIdsWithRelations(array $npcIds, array $relations): Collection;
}
