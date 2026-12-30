<?php

namespace App\Repositories\Database;

use App\Models\CombatLog\SpellProperty;
use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCooldownSource;
use App\Models\Spell\SpellMissType;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Service\CombatLog\DataExtractors\Characteristics\CharacteristicEvidenceRule;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class SpellRepository extends DatabaseRepository implements SpellRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(Spell::class);
    }

    public function getMissingSpellIds(): array
    {
        return NpcSpell::query()
            ->leftJoin('spells', 'npc_spells.spell_id', '=', 'spells.id')
            ->whereNull('spells.id') // Ensure spell doesn't exist in spells table
            ->distinct()
            ->pluck('npc_spells.spell_id')
            ->toArray();
    }
    /**
     * @param  Collection<int, int>|Collection<int, Spell> $spellIds
     * @return Collection<int, Spell>
     */
    public function findAllById(Collection $spellIds): Collection
    {
        return Spell::query()
            ->whereIn('id', $spellIds)
            ->get()
            ->keyBy('id');
    }

    public function getSchoolsMasksById(array $spellIds): array
    {
        return Spell::query()
            ->toBase()
            ->whereIn('id', $spellIds)
            ->pluck('schools_mask', 'id')
            ->map(static fn($schoolsMask) => (int)$schoolsMask)
            ->all();
    }

    public function findSchoolsMask(int $spellId): ?int
    {
        $schoolsMask = Spell::query()->whereKey($spellId)->value('schools_mask');

        return $schoolsMask === null ? null : (int)$schoolsMask;
    }

    public function setMissingSchoolsMask(int $spellId, int $schoolsMask): int
    {
        return Spell::query()
            ->whereKey($spellId)
            ->where('schools_mask', 0)
            ->update(['schools_mask' => $schoolsMask]);
    }

    public function getCategoriesById(array $spellIds): array
    {
        return Spell::query()
            ->toBase()
            ->whereIn('id', $spellIds)
            ->pluck('category', 'id')
            ->all();
    }

    public function getRowsById(array $spellIds, array $columns): Collection
    {
        return Spell::query()
            ->toBase()
            ->whereIn('id', $spellIds)
            ->get(['id', ...$columns])
            ->keyBy('id');
    }

    public function findAllByIdWithTooltipRelations(Collection $spellIds): Collection
    {
        return Spell::query()
            ->with('descriptionTranslation')
            ->whereIn('id', $spellIds)
            ->get()
            ->keyBy('id');
    }

    public function getForDamageCalibration(?array $spellIds = null): Collection
    {
        return Spell::query()
            ->whereNotNull('description_format')
            ->when($spellIds !== null, static fn(Builder $query) => $query->whereKey($spellIds))
            ->orderBy('id')
            ->get(['id', 'description_format', 'description_values', 'damage_multiplier', 'healing_multiplier']);
    }

    public function getForDescriptionImport(int $gameVersionId): Collection
    {
        return Spell::query()
            ->select(['id', 'description_template', 'description_format', 'description_values', 'damage_multiplier', 'healing_multiplier'])
            ->where('game_version_id', $gameVersionId)
            ->get();
    }

    public function updateDescription(int $spellId, ?string $descriptionTemplate, ?string $descriptionFormat, ?array $descriptionValues): void
    {
        Spell::query()->whereKey($spellId)->update([
            'description_template' => $descriptionTemplate,
            'description_format'   => $descriptionFormat,
            'description_values'   => $descriptionValues === null ? null : json_encode($descriptionValues),
        ]);
    }

    public function flagPvpTalents(int $gameVersionId, array $spellIds): int
    {
        return Spell::query()
            ->where('game_version_id', $gameVersionId)
            ->whereIn('id', $spellIds)
            ->where('is_pvp_talent', false)
            ->update(['is_pvp_talent' => true]);
    }

    public function unflagPvpTalentsExcept(int $gameVersionId, array $spellIds): int
    {
        // whereNotIn() with an empty list matches every row
        if ($spellIds === []) {
            return 0;
        }

        return Spell::query()
            ->where('game_version_id', $gameVersionId)
            ->whereNotIn('id', $spellIds)
            ->where('is_pvp_talent', true)
            ->update(['is_pvp_talent' => false]);
    }

    public function getForCooldownImport(int $gameVersionId): Collection
    {
        return Spell::query()
            ->select(['id', 'category', 'cooldown_ms', 'charges', 'charge_cooldown_ms', 'cooldown_source'])
            ->where('game_version_id', $gameVersionId)
            ->get();
    }

    public function updateCooldown(int $spellId, int $cooldownMs, ?int $charges, ?int $chargeCooldownMs, SpellCooldownSource $cooldownSource): void
    {
        Spell::query()->whereKey($spellId)->update([
            'cooldown_ms'        => $cooldownMs,
            'charges'            => $charges,
            'charge_cooldown_ms' => $chargeCooldownMs,
            'cooldown_source'    => $cooldownSource->value,
        ]);
    }

    public function getForTuningSnapshot(int $gameVersionId): Collection
    {
        return Spell::query()
            ->where('game_version_id', $gameVersionId)
            ->get(['id', 'game_version_id', 'description_format', 'description_values', 'icon_name', 'dispel_type']);
    }

    public function getNamesById(Collection $spellIds): Collection
    {
        return Spell::query()->whereIn('id', $spellIds)->pluck('name', 'id');
    }

    public function findOrFailWithGameVersion(int $spellId): Spell
    {
        return Spell::with('gameVersion')->findOrFail($spellId);
    }

    public function getNotFetchedAfter(CarbonInterface $fetchedAt): Collection
    {
        return Spell::with('gameVersion')
            ->whereNull('fetched_data_at')
            ->orWhere('fetched_data_at', '<=', $fetchedAt)
            ->get();
    }

    public function chunkAll(int $chunkSize, Closure $callback): void
    {
        Spell::chunk($chunkSize, $callback);
    }

    public function updateDamageMultiplier(int $spellId, float $damageMultiplier, ?float $healingMultiplier = null): void
    {
        Spell::query()->whereKey($spellId)->update([
            'damage_multiplier'  => $damageMultiplier,
            'healing_multiplier' => $healingMultiplier,
        ]);
    }

    /**
     * The effects come along because {@see CharacteristicEvidenceRule} judges every one of these spells on
     * them, and the extraction pipeline holds this catalog for the whole run.
     *
     * @return Collection<int, Spell>
     */
    public function getAllWithCharacteristic(): Collection
    {
        return Spell::query()
            ->whereNotNull('characteristic_id')
            // A PvP talent cannot be pressed in a dungeon, so an observation attributed to one is a
            // mis-parse rather than evidence
            ->where('is_pvp_talent', false)
            ->with('spellEffects')
            ->get()
            ->keyBy('id');
    }

    /**
     * @return Collection<int, Spell>
     */
    public function getAllKeyedWithSpellDungeons(): Collection
    {
        return Spell::with('spellDungeons')
            ->get()
            ->keyBy('id');
    }

    /**
     * @return Collection<int, int>
     */
    public function getHiddenOnMapSpellIds(): Collection
    {
        return Spell::query()
            ->where('hidden_on_map', true)
            ->pluck('id');
    }

    public function getVisibleWithNpc(): Collection
    {
        return Spell::query()
            ->visible()
            ->whereIn('id', NpcSpell::query()->select('spell_id'))
            ->get()
            ->keyBy('id');
    }

    public function getVisibleOnNpcsOf(Spell $spell): Collection
    {
        return Spell::query()
            ->visible()
            ->whereIn('id', NpcSpell::query()
                ->select('spell_id')
                ->whereIn('npc_id', NpcSpell::query()->select('npc_id')->where('spell_id', $spell->id)))
            ->get();
    }

    public function getHiddenAsDuplicate(): Collection
    {
        return Spell::query()
            ->where('hidden_on_map', true)
            ->whereNotNull('duplicate_of_spell_id')
            ->get()
            ->keyBy('id');
    }

    public function hideAsDuplicate(array $keptIdByHiddenId): int
    {
        $hidden = 0;
        foreach ($keptIdByHiddenId as $hiddenId => $keptId) {
            $hidden += Spell::query()
                ->visible()
                ->whereNull('visibility_set_by_admin_at')
                ->whereKey($hiddenId)
                ->update(['hidden_on_map' => true, 'duplicate_of_spell_id' => $keptId]);
        }

        return $hidden;
    }

    public function lockForUpdate(Collection $spellIds): void
    {
        Spell::query()->whereIn('id', $spellIds)->orderBy('id')->lockForUpdate()->toBase()->get(['id']);
    }

    public function setVisibilityByAdmin(Collection $spellIds, bool $hiddenOnMap): void
    {
        Spell::query()->whereIn('id', $spellIds)->update([
            'hidden_on_map'              => $hiddenOnMap,
            'visibility_set_by_admin_at' => now(),
            'duplicate_of_spell_id'      => null,
        ]);
    }

    public function getCharacteristicSpellsForCategory(string $category, ?MappingVersion $mappingVersion): Collection
    {
        return Spell::query()
            ->where('category', $category)
            ->whereNotNull('characteristic_id')
            // A PvP talent is unavailable in a dungeon, so listing it as crowd control for one is a
            // lie the player only finds out about mid-pull
            ->where('is_pvp_talent', false)
            // What the spell links' hover tooltips read in a non-English locale
            ->with('descriptionTranslation')
            ->when($mappingVersion !== null, static fn($q) => $q->where('game_version_id', $mappingVersion?->game_version_id))
            ->with('characteristic')
            ->get();
    }

    public function getVisibleSpellsByCounterBitForDungeon(int $counterBit, Dungeon $dungeon, ?MappingVersion $mappingVersion): Collection
    {
        return Spell::query()
            ->visible()
            // What the spell links' hover tooltips read in a non-English locale
            ->with('descriptionTranslation')
            ->whereRaw('counters_mask & ? != 0', [$counterBit])
            ->when($mappingVersion !== null, static fn($q) => $q->where('game_version_id', $mappingVersion?->game_version_id))
            ->whereIn('id', static function ($query) use ($dungeon): void {
                $query->select('spell_id')->from('spell_dungeons')->where('dungeon_id', $dungeon->id);
            })
            ->get();
    }

    public function countWithPropertyInDungeons(SpellProperty $property, Collection $dungeonIds): int
    {
        return $this->withPropertyInDungeons($property, $dungeonIds)->count();
    }

    public function chunkWithPropertyInDungeons(SpellProperty $property, Collection $dungeonIds, int $chunkSize, Closure $callback): void
    {
        $this->withPropertyInDungeons($property, $dungeonIds)->chunkById($chunkSize, $callback);
    }

    public function getVisibleReflectedSpellsForDungeon(Dungeon $dungeon, ?MappingVersion $mappingVersion): Collection
    {
        return Spell::query()
            ->visible()
            ->with('descriptionTranslation')
            ->whereRaw('miss_types_mask & ? != 0', [SpellMissType::Reflect->value])
            ->when($mappingVersion !== null, static fn($q) => $q->where('game_version_id', $mappingVersion?->game_version_id))
            ->whereIn('id', static function ($query) use ($dungeon): void {
                $query->select('spell_id')->from('spell_dungeons')->where('dungeon_id', $dungeon->id);
            })
            ->get();
    }

    /**
     * @return Collection<int, Spell>
     */
    public function getAllWithGameVersionKeyedById(?Dungeon $dungeon = null): Collection
    {
        return Spell::with('gameVersion')
            ->when(
                $dungeon !== null,
                fn(Builder $builder) => $builder->whereRelation('spellDungeons', 'dungeon_id', $dungeon?->id),
            )
            ->get()
            ->keyBy('id');
    }

    /**
     * @param  array<int, string>     $relations
     * @return Collection<int, Spell>
     */
    public function getByCategory(
        string $category,
        bool   $includePvpTalents,
        array  $relations,
        ?int   $characterClassSpecializationId = null,
    ): Collection {
        return Spell::query()
            ->with($relations)
            ->where('category', $category)
            ->when(!$includePvpTalents, static fn(Builder $query) => $query->where('is_pvp_talent', false))
            ->when($characterClassSpecializationId !== null, static fn(Builder $query) => $query->where(
                static fn(Builder $query) => $query
                    ->whereDoesntHave('spellSpecializations')
                    ->orWhereHas(
                        'spellSpecializations',
                        static fn(Builder $query) => $query->where('character_class_specialization_id', $characterClassSpecializationId),
                    ),
            ))
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, Spell>
     */
    public function getSelectable(): Collection
    {
        return Spell::query()->where('selectable', true)->orderBy('category')->orderBy('id')->get();
    }

    /**
     * @param  array<int, int>      $spellIds
     * @return Collection<int, int>
     */
    public function getSelectableIds(array $spellIds): Collection
    {
        return Spell::query()->where('selectable', true)->whereIn('id', $spellIds)->pluck('id')->map(static fn($id) => (int)$id);
    }

    /**
     * @param  Collection<int, int> $dungeonIds
     * @return Builder<Spell>
     */
    private function withPropertyInDungeons(SpellProperty $property, Collection $dungeonIds): Builder
    {
        $query = Spell::query()
            ->whereIn('id', static function ($q) use ($dungeonIds): void {
                $q->select('spell_id')->from('spell_dungeons')->whereIn('dungeon_id', $dungeonIds);
            });

        return match (true) {
            $property === SpellProperty::Aura   => $query->where('aura', true),
            $property === SpellProperty::Debuff => $query->where('debuff', true),
            $property->isCounter()              => $query->whereRaw('counters_mask & ? != 0', [$property->maskBit()]),
            $property->isImmunityBypass()       => $query->whereRaw('bypasses_immunities_mask & ? != 0', [$property->maskBit()]),
            default                             => $query->whereRaw('miss_types_mask & ? != 0', [$property->maskBit()]),
        };
    }
}
