<?php

namespace App\Repositories\Database\Npc;

use App\Logic\Datatables\ColumnHandler\Npc\NameColumnHandler;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class NpcRepository extends DatabaseRepository implements NpcRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(Npc::class);
    }

    public function getNamesById(Collection $npcIds): Collection
    {
        return Npc::query()->whereKey($npcIds)->pluck('name', 'id');
    }

    public function getWithEnglishNameByDungeonId(int $dungeonId): Collection
    {
        return Npc::selectRaw('npcs.id, npc_name_translations.translation as name')
            ->leftJoin('translations as npc_name_translations', function (JoinClause $clause) {
                $clause->on('npc_name_translations.key', '=', 'npcs.name')
                    ->where('npc_name_translations.locale', '=', 'en_US');
            })
            ->join('npc_dungeons', 'npc_dungeons.npc_id', '=', 'npcs.id')
            ->where('npc_dungeons.dungeon_id', $dungeonId)
            ->get([
                'name',
                'id',
            ]);
    }

    public function chunkAll(int $chunkSize, Closure $callback): void
    {
        Npc::chunk($chunkSize, $callback);
    }

    public function chunkWithDungeonsAndSpellDungeons(?int $npcId, int $chunkSize, Closure $callback): void
    {
        Npc::with(['npcDungeons', 'npcSpells.spell.spellDungeons'])
            ->when($npcId !== null, static fn(Builder $query) => $query->where('id', $npcId))
            ->chunk($chunkSize, $callback);
    }

    /**
     * @return Collection<int, Npc>
     */
    public function getInUseNpcs(MappingVersion $mappingVersion): Collection
    {
        $mappingVersion->load('dungeon');

        return Npc::select('npcs.*')
            // Scoped to this mapping version, so a boss/NPC with no npc_enemy_forces row for the CURRENT mapping
            // version correctly joins to NULL - even when older mapping versions do have a forces row for it. An
            // unscoped join would match those older rows instead, and the below OR-NULL check would then never
            // trigger, wrongly excluding the NPC from this mapping version's in-use list.
            ->leftJoin('npc_enemy_forces', function (JoinClause $join) use ($mappingVersion) {
                $join->on('npcs.id', '=', 'npc_enemy_forces.npc_id')
                    ->where('npc_enemy_forces.mapping_version_id', $mappingVersion->id);
            })
            ->join('npc_dungeons', 'npc_dungeons.npc_id', '=', 'npcs.id')
            // Enemy forces may not be set for this mapping version, that means we assume 0 - they MAY be missing
            // entirely for bosses or for other exceptions listed below. The join above already scopes
            // npc_enemy_forces to this mapping version, so a missing row simply joins to NULL here.
            ->where('npc_dungeons.dungeon_id', $mappingVersion->dungeon_id)
            ->when($mappingVersion->dungeon->key === DungeonKey::NELTHARIONS_LAIR->value, function (Builder $builder) {
                $builder->orWhereIn('npcs.id', [
                    // Burning Geodes are in the mapping but give 0 enemy forces.
                    // They're in the mapping because they're dangerous af
                    101437,
                ]);
            })
            ->when($mappingVersion->dungeon->key === DungeonKey::THE_NECROTIC_WAKE->value, function (Builder $builder) {
                $builder->orWhereIn('npcs.id', [
                    // Necrotic Wake:
                    // Brittlebone Warrior is in the mapping but gives 0 enemy forces.
                    163122,
                    // Brittlebone Mage
                    163126,
                    // Brittlebone Crossbowman
                    166079,
                    // Spare Parts
                    166264,
                    // Goregrind Bits
                    163622,
                    // Rotspew Leftovers
                    163623,
                ]);
            })
            ->when($mappingVersion->dungeon->key === DungeonKey::HALLS_OF_INFUSION->value, function (Builder $builder) {
                $builder->orWhereIn('npcs.id', [
                    // Aqua Ragers are in the mapping but give 0 enemy forces - so would be excluded.
                    // They're in the mapping because they are a significant drain on time and excluding them would raise questions about why they're gone
                    190407,
                ]);
            })
            ->when($mappingVersion->dungeon->key === DungeonKey::BRACKENHIDE_HOLLOW->value, function (Builder $builder) {
                $builder->orWhereIn('npcs.id', [
                    // Witherlings that are a significant nuisance to be included in the mapping. They give 0 enemy forces.
                    194273,
                    // Rotfang Hyena are part of Gutshot boss but, they are part of the mapping. They give 0 enemy forces.
                    194745,
                    // Wild Lashers give 0 enemy forces but are in the mapping regardless
                    191243,
                    // Wither Slashers give 0 enemy forces but are in the mapping regardless
                    194469,
                    // Gutstabbers give 0 enemy forces but are in the mapping regardless
                    197857,
                ]);
            })
            ->when($mappingVersion->dungeon->key === DungeonKey::THE_NOKHUD_OFFENSIVE->value, function (
                Builder $builder,
            ) {
                $builder->orWhereIn('npcs.id', [
                    // War Ohuna gives 0 enemy forces but is in the mapping regardless
                    192803,
                    // Stormsurge Totem gives 0 enemy forces but is in the mapping regardless
                    194897,
                    // Unstable Squall gives 0 enemy forces but is in the mapping regardless
                    194895,
                    // Primal Gust gives 0 enemy forces but is in the mapping regardless
                    195579,
                ]);
            })
            ->when(in_array($mappingVersion->dungeon->key, [
                DungeonKey::DAWN_OF_THE_INFINITE_GALAKRONDS_FALL->value,
                DungeonKey::DAWN_OF_THE_INFINITE_MUROZONDS_RISE->value,
            ]), function (Builder $builder) {
                $builder->orWhereIn('npcs.id', [
                    // Temporal Deviation gives 0 enemy forces but is in the mapping regardless
                    206063,
                    // Iridikron's Creation
                    204918,
                ]);
            })
            ->when($mappingVersion->dungeon->key === DungeonKey::CITY_OF_THREADS->value, function (Builder $builder) {
                $builder->orWhereIn('npcs.id', [
                    // Eye of the Queen gives 0 enemy forces but is in the mapping regardless
                    220003,
                ]);
            })
            ->when($mappingVersion->dungeon->key === DungeonKey::WINDRUNNER_SPIRE->value, function (Builder $builder) {
                $builder->whereNotIn('npcs.id', [
                    // Haunting Grunt gives 0 enemy forces, they are summoned by Commander Kroluk but they are never actually summoned
                    // As such they would be assigned to enemies in the mapping, this prevents Haunting Grunts from being assigned at all
                    232446,
                ]);
            })
            ->when($mappingVersion->dungeon->key === DungeonKey::SKYREACH->value, function (Builder $builder) {
                $builder->whereNotIn('npcs.id', [
                    // Solar Orb gives 0 enemy forces
                    251880,
                ]);
            })
            ->get();
    }

    /**
    /**
     * @param  Collection<int, Npc>|null $inUseNpcs
     * @return Collection<int, int>
     */
    public function getInUseNpcIds(MappingVersion $mappingVersion, ?Collection $inUseNpcs = null): Collection
    {
        return ($inUseNpcs ?? $this->getInUseNpcs($mappingVersion))
            ->pluck('id')
            // Brackenhide Hollow:  Odd exception to make Brackenhide Gnolls show up. They aren't in the MDT mapping, so
            // they don't get npc_enemy_forces pushed. But we do need them to show up for us since they convert
            // into Witherlings which ARE on the mapping. Without this exception, they wouldn't turn up and the
            // Witherlings would never get mapped properly
            ->push(194373);
    }

    /**
     * @param  Collection<int, int> $npcIds
     * @return Collection<int, Npc>
     */
    public function findAllByIdWithTooltipRelations(Collection $npcIds): Collection
    {
        return Npc::query()
            ->whereIn('id', $npcIds)
            ->with(['classification', 'type', 'characteristics', 'npcHealths'])
            ->get()
            ->keyBy('id');
    }

    public function findAllById(Collection $npcIds): Collection
    {
        return Npc::query()
            ->whereIn('id', $npcIds)
            ->get()
            ->keyBy('id');
    }

    public function getExistingIds(array $npcIds): Collection
    {
        return Npc::query()
            ->whereIn('id', $npcIds)
            ->pluck('id');
    }

    public function findAllByIdWithNpcSpells(array $npcIds): Collection
    {
        return Npc::with('npcSpells')
            ->whereIn('id', $npcIds)
            ->get()
            ->keyBy('id');
    }

    public function findAllByIdWithNpcCharacteristics(array $npcIds): Collection
    {
        return Npc::with('npcCharacteristics')
            ->whereIn('id', $npcIds)
            ->get()
            ->keyBy('id');
    }

    public function findAllByIdWithNpcHealths(Collection $npcIds): Collection
    {
        return Npc::query()
            ->with('npcHealths')
            ->whereIn('id', $npcIds)
            ->get()
            ->keyBy('id');
    }

    public function getEncounterIdsByNpcId(): Collection
    {
        return Npc::query()->whereNotNull('encounter_id')->orderBy('id')->pluck('encounter_id', 'id');
    }

    /**
     * @return Builder<Npc>
     */
    public function getAdminListBuilder(string $locale): Builder
    {
        $fallbackLocale = config('app.fallback_locale');

        $builder = Npc::with([
            'type',
            'classification',
            'enemyForces',
        ])
            ->selectRaw(sprintf(
                'npcs.*, %s as name, GROUP_CONCAT(DISTINCT %s SEPARATOR ", ") AS dungeon_names, COUNT(enemies.id) as enemy_count',
                NameColumnHandler::GROUPED_NAME_EXPRESSION,
                self::ADMIN_LIST_DUNGEON_NAME_EXPRESSION,
            ))
            ->leftJoin('npc_dungeons', 'npcs.id', '=', 'npc_dungeons.npc_id')
            ->leftJoin('dungeons', 'npc_dungeons.dungeon_id', '=', 'dungeons.id')
            ->leftJoin('translations as dungeon_translations', static function (JoinClause $clause) use ($locale) {
                $clause->on('dungeon_translations.key', '=', 'dungeons.name')
                    ->where('dungeon_translations.locale', '=', $locale);
            })
            ->leftJoin('translations as dungeon_fallback_translations', static function (JoinClause $clause) use ($fallbackLocale) {
                $clause->on('dungeon_fallback_translations.key', '=', 'dungeons.name')
                    ->where('dungeon_fallback_translations.locale', '=', $fallbackLocale);
            });

        return NameColumnHandler::joinNameTranslations($builder, $locale, $fallbackLocale)
            ->leftJoin('mapping_versions', static function (JoinClause $clause) {
                $clause->on('mapping_versions.dungeon_id', '=', 'dungeons.id')
                    ->whereRaw('mapping_versions.id = (SELECT MAX(mv2.id) FROM mapping_versions mv2 WHERE mv2.dungeon_id = dungeons.id)');
            })
            ->leftJoin('enemies', static function (JoinClause $clause) {
                $clause->on('enemies.npc_id', '=', 'npcs.id')
                    ->on('enemies.mapping_version_id', '=', 'mapping_versions.id');
            })
            ->groupBy('npcs.id');
    }

    public function getNpcsByCharacteristicIdForDungeon(Dungeon $dungeon, ?MappingVersion $mappingVersion, Collection $characteristicIds): Collection
    {
        /** @var Collection<int, Collection<int, Npc>> $npcsByCharacteristicId */
        $npcsByCharacteristicId = Npc::query()
            ->join('npc_characteristics', 'npc_characteristics.npc_id', '=', 'npcs.id')
            ->join('enemies', 'enemies.npc_id', '=', 'npcs.id')
            ->join('mapping_versions', 'enemies.mapping_version_id', '=', 'mapping_versions.id')
            ->where('mapping_versions.dungeon_id', $dungeon->id)
            ->when($mappingVersion !== null, static fn($q) => $q->where('mapping_versions.id', $mappingVersion?->id))
            ->whereIn('npc_characteristics.characteristic_id', $characteristicIds)
            ->select('npcs.*', 'npc_characteristics.characteristic_id')
            // classification/type/characteristics/npcHealths are what the NPC links' hover
            // tooltips read
            ->with(['classification', 'type', 'characteristics', 'npcHealths'])
            ->distinct()
            ->orderBy('npcs.id')
            ->get()
            ->groupBy('characteristic_id');

        return $npcsByCharacteristicId;
    }

    public function getNpcsBySpellIdForDungeon(Dungeon $dungeon, ?MappingVersion $mappingVersion, Collection $spellIds): Collection
    {
        /** @var Collection<int, Collection<int, Npc>> $npcsBySpellId */
        $npcsBySpellId = Npc::query()
            ->join('npc_spells', 'npc_spells.npc_id', '=', 'npcs.id')
            ->join('enemies', 'enemies.npc_id', '=', 'npcs.id')
            ->join('mapping_versions', 'enemies.mapping_version_id', '=', 'mapping_versions.id')
            ->where('mapping_versions.dungeon_id', $dungeon->id)
            ->when($mappingVersion !== null, static fn($q) => $q->where('mapping_versions.id', $mappingVersion?->id))
            ->whereIn('npc_spells.spell_id', $spellIds)
            ->select('npcs.*', 'npc_spells.spell_id')
            // classification/type/characteristics/npcHealths are what the NPC links' hover tooltips
            // read
            ->with(['classification', 'type', 'characteristics', 'npcHealths'])
            ->distinct()
            ->get()
            ->groupBy('spell_id');

        return $npcsBySpellId;
    }

    /**
     * @return Collection<int, Npc>
     */
    public function getForBolsteringWhitelistDropdown(): Collection
    {
        return Npc::join('npc_dungeons', 'npc_dungeons.npc_id', '=', 'npcs.id')
            ->join('dungeons', 'npc_dungeons.dungeon_id', '=', 'dungeons.id')
            ->join('translations', static function (JoinClause $join) {
                $join->on('translations.key', '=', 'npcs.name')
                    ->where('translations.locale', '=', 'en_US');
            })
            ->selectRaw('npcs.*, npc_dungeons.dungeon_id as dungeon_id')
            ->orderByRaw('npc_dungeons.dungeon_id, name')
            ->get();
    }

    /**
     * @return LengthAwarePaginator<int, Npc>
     */
    public function paginateWithSpells(?Dungeon $dungeon, int $perPage): LengthAwarePaginator
    {
        return Npc::when($dungeon !== null, fn(Builder $builder) => $builder->join('npc_dungeons', 'npc_dungeons.npc_id', '=', 'npcs.id')
            ->select('npcs.*')
            ->where('npc_dungeons.dungeon_id', $dungeon?->id))->with('npcSpells')
            ->has('npcSpells')
            ->paginate($perPage);
    }

    /**
     * @return Collection<int, Npc>
     */
    public function getWithoutDisplayId(): Collection
    {
        return Npc::with(['dungeons'])->whereNull('display_id')->get();
    }

    /**
     * @param array<int, string> $relations
     */
    public function findWithRelations(int $npcId, array $relations): ?Npc
    {
        return Npc::query()->with($relations)->whereKey($npcId)->first();
    }

    /**
     * @param  array<int, int>      $npcIds
     * @param  array<int, string>   $relations
     * @return Collection<int, Npc>
     */
    public function getByIdsWithRelations(array $npcIds, array $relations): Collection
    {
        return Npc::query()
            ->with($relations)
            ->whereIn('id', $npcIds)
            ->orderBy('id')
            ->get();
    }
}
