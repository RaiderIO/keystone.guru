<?php

namespace App\Repositories\Database\Mapping;

use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Mapping\MappingVersionRepositoryInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;

class MappingVersionRepository extends DatabaseRepository implements MappingVersionRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(MappingVersion::class);
    }

    /**
     * @return Collection<int, MappingVersion>
     */
    public function getAllOrderedByDungeonId(): Collection
    {
        return MappingVersion::orderBy('dungeon_id')->get();
    }

    /**
     * @param Closure(Collection<int, MappingVersion>): void $callback
     */
    public function chunkWithoutMdtAddonVersion(int $chunkSize, Closure $callback): void
    {
        MappingVersion::query()
            ->whereNull('mdt_addon_version')
            ->whereNotNull('created_at')
            ->chunkById($chunkSize, $callback);
    }

    /**
     * @return Collection<int, MappingVersion>
     */
    public function getNewestPerGameVersion(int $dungeonId): Collection
    {
        return MappingVersion::query()
            ->where('dungeon_id', $dungeonId)
            ->orderByDesc('version')
            ->get()
            ->unique('game_version_id')
            ->values()
            ->toBase();
    }

    public function getMdtSynced(Dungeon $dungeon, int $gameVersionId): Collection
    {
        return $dungeon->mappingVersions()
            ->where('game_version_id', $gameVersionId)
            ->where('mdt_changes_pending', false)
            ->reorder('mapping_versions.version', 'asc')
            ->without('dungeon')
            ->get();
    }

    public function findNewestMdtSynced(Dungeon $dungeon, int $gameVersionId): ?MappingVersion
    {
        /** @var MappingVersion|null */
        return $dungeon->mappingVersions()
            ->where('game_version_id', $gameVersionId)
            ->where('mdt_changes_pending', false)
            ->reorder('mapping_versions.version', 'desc')
            ->without('dungeon')
            ->first();
    }

    public function insertGetId(array $attributes): int
    {
        return MappingVersion::insertGetId($attributes);
    }

    public function findWithRelations(int $mappingVersionId, array $relations): ?MappingVersion
    {
        return MappingVersion::query()->with($relations)->find($mappingVersionId);
    }

    public function getAllWithRelations(array $relations, ?int $dungeonId = null): Collection
    {
        $query = MappingVersion::with($relations);
        if ($dungeonId !== null) {
            $query->where('dungeon_id', $dungeonId);
        }

        return $query->get();
    }

    public function getByDungeonIds(Collection $dungeonIds): Collection
    {
        return MappingVersion::whereIn('dungeon_id', $dungeonIds)->get();
    }

    public function getGameVersionKeysByDungeonId(Collection $dungeonIds): Collection
    {
        /** @var Collection<int, array<int, string>> $result */
        $result = MappingVersion::query()
            ->join('game_versions', 'game_versions.id', '=', 'mapping_versions.game_version_id')
            ->whereIn('mapping_versions.dungeon_id', $dungeonIds)
            ->distinct()
            ->orderBy('game_versions.id')
            ->toBase()
            ->get(['mapping_versions.dungeon_id', 'game_versions.id', 'game_versions.key'])
            ->groupBy('dungeon_id')
            ->map(static fn(Collection $rows) => $rows->pluck('key')->all());

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function getNewestOfVisibleDungeons(): Collection
    {
        return MappingVersion::query()
            ->without('gameVersion')
            ->whereHas('dungeon', static fn(Builder $dungeonQuery) => $dungeonQuery
                ->where('dungeons.active', true)
                ->whereHas('expansion', static fn(Builder $expansionQuery) => $expansionQuery->where('expansions.active', true)))
            ->whereNotExists(static fn(QueryBuilder $newerQuery) => $newerQuery
                ->from('mapping_versions', 'newer_mapping_versions')
                ->whereColumn('newer_mapping_versions.dungeon_id', 'mapping_versions.dungeon_id')
                ->whereColumn('newer_mapping_versions.game_version_id', 'mapping_versions.game_version_id')
                ->whereColumn('newer_mapping_versions.version', '>', 'mapping_versions.version'))
            ->orderBy('dungeon_id')
            ->orderBy('game_version_id')
            ->get()
            ->toBase();
    }
}
