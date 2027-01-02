<?php

namespace App\Repositories\Database;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class DungeonRepository extends DatabaseRepository implements DungeonRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(Dungeon::class);
    }
    /**
     * @return Collection<int, int>
     */
    public function getAllMapIds(): Collection
    {
        return Dungeon::whereNotNull('map_id')->get('map_id')->pluck('map_id')->unique();
    }

    public function getByChallengeModeIdOrFail(int $challengeModeId): Dungeon
    {
        // Order by descending id so we get the most recent dungeon in case challenge modes overlap
        return Dungeon::where('challenge_mode_id', $challengeModeId)
            ->orderByDesc('id')
            ->firstOrFail();
    }

    public function getMappingVersionByVersion(Dungeon $dungeon, GameVersion $gameVersion, int $version): ?MappingVersion
    {
        // `version` is only unique per game_version_id (see #3720/#3754) - scoped explicitly by
        // $gameVersion rather than left ambiguous.
        /** @var MappingVersion|null $mappingVersion */
        $mappingVersion = $dungeon->mappingVersions()
            ->where('game_version_id', $gameVersion->id)
            ->where('version', $version)
            ->first();

        return $mappingVersion;
    }

    public function getByInstanceId(int $instanceId): ?Dungeon
    {
        return Dungeon::where('instance_id', $instanceId)->first();
    }

    public function getByMappingVersion(int $challengeModeId, GameVersion $gameVersion, ?int $mappingVersion): ?Dungeon
    {
        if ($mappingVersion === null) {
            return null;
        }

        // Order by descending id so we get the most recent dungeon in case challenge modes overlap.
        // Both conditions must match the SAME mapping version row - two separate whereRelation() calls
        // would each be their own EXISTS clause and could each be satisfied by a different row.
        return Dungeon::where('challenge_mode_id', $challengeModeId)
            ->orderByDesc('id')
            ->whereHas('mappingVersions', function (Builder $query) use ($mappingVersion, $gameVersion): void {
                $query->where('version', $mappingVersion)
                    ->where('game_version_id', $gameVersion->id);
            })
            ->first();
    }

    /**
     * @return Collection<int, Dungeon>
     */
    public function getActiveForGameVersion(GameVersion $gameVersion): Collection
    {
        return Dungeon::query()
            ->active()
            ->forGameVersion($gameVersion)
            ->get();
    }

    public function getIdsWithMappingVersionInGameVersions(Collection $dungeonIds, array $gameVersionIds): Collection
    {
        return Dungeon::query()
            ->whereKey($dungeonIds)
            ->whereHas('mappingVersions', static function (Builder $query) use ($gameVersionIds) {
                $query->whereIn('game_version_id', $gameVersionIds);
            })
            ->pluck('id');
    }

    public function getSelectValues(): Collection
    {
        return Dungeon::query()
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(static fn(Dungeon $dungeon): array => [
                'id'   => $dungeon->id,
                'name' => $dungeon->name,
            ]);
    }

    public function getAllWithMappingVersionsForAdminList(): Collection
    {
        return Dungeon::with(['mappingVersions'])
            ->select('dungeons.*')
            ->join('expansions', 'expansions.id', 'dungeons.expansion_id')
            ->orderByDesc('expansions.released_at')
            ->orderBy('dungeons.name')
            ->get();
    }

    /**
     * @param  array<int, int>          $dungeonIds
     * @return Collection<int, Dungeon>
     */
    public function getByIds(array $dungeonIds): Collection
    {
        return Dungeon::whereIn('id', $dungeonIds)->get();
    }

    /**
     * @param  array<int, int>          $zoneIds
     * @return Collection<int, Dungeon>
     */
    public function getByZoneIds(array $zoneIds): Collection
    {
        return Dungeon::whereIn('zone_id', $zoneIds)->get();
    }

    /**
     * @return Collection<int, Dungeon>
     */
    public function getAllWithMappingVersions(): Collection
    {
        return Dungeon::with(['mappingVersions', 'mappingVersions.dungeon'])->get();
    }

    public function getActiveWithMappingVersions(): Collection
    {
        return Dungeon::query()
            ->active()
            ->with('mappingVersions')
            ->orderBy('id')
            ->get();
    }

    public function getActiveInActiveExpansions(?string $expansionKey = null, ?GameVersion $gameVersion = null): Collection
    {
        return Dungeon::query()
            ->select('dungeons.*')
            ->join('expansions', 'dungeons.expansion_id', '=', 'expansions.id')
            ->where('expansions.active', true)
            ->where('dungeons.active', true)
            ->when($expansionKey !== null, static fn(Builder $query) => $query->where('expansions.key', $expansionKey))
            ->when($gameVersion, static fn(Builder $query, GameVersion $gameVersion) => $query->forGameVersion($gameVersion))
            ->with(['expansion', 'floors', 'dungeonSpeedrunDifficulties'])
            ->orderBy('dungeons.id')
            ->get();
    }

    public function findActiveInActiveExpansionByKeyOrSlug(string $keyOrSlug): ?Dungeon
    {
        return Dungeon::query()
            ->select('dungeons.*')
            ->join('expansions', 'dungeons.expansion_id', '=', 'expansions.id')
            ->where('expansions.active', true)
            ->where('dungeons.active', true)
            ->where(static fn(Builder $query) => $query->where('dungeons.key', $keyOrSlug)->orWhere('dungeons.slug', $keyOrSlug))
            ->first();
    }
}
