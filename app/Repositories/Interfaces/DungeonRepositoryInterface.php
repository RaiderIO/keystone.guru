<?php

namespace App\Repositories\Interfaces;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method Dungeon                  create(array<string, mixed> $attributes)
 * @method Dungeon|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method Dungeon                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method Dungeon                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                     save(Dungeon $model)
 * @method bool                     update(Dungeon $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                     delete(Dungeon $model)
 * @method Collection<int, Dungeon> all()
 * @method bool                     exists(array<string, mixed> $columns)
 */
interface DungeonRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Every known map_id; dungeons without one are left out.
     *
     * @return Collection<int, int>
     */
    public function getAllMapIds(): Collection;

    public function getByChallengeModeIdOrFail(int $challengeModeId): Dungeon;

    public function getMappingVersionByVersion(Dungeon $dungeon, GameVersion $gameVersion, int $version): ?MappingVersion;

    public function getByInstanceId(int $instanceId): ?Dungeon;

    public function getByMappingVersion(int $challengeModeId, GameVersion $gameVersion, ?int $mappingVersion): ?Dungeon;

    /**
     * @return Collection<int, Dungeon>
     */
    public function getActiveForGameVersion(GameVersion $gameVersion): Collection;

    /**
     * @param  Collection<int, int> $dungeonIds
     * @param  array<int, int>      $gameVersionIds
     * @return Collection<int, int> The ids of $dungeonIds with a mapping version in any of $gameVersionIds
     */
    public function getIdsWithMappingVersionInGameVersions(Collection $dungeonIds, array $gameVersionIds): Collection;

    /**
     * Every dungeon's id and name (a translation key), for a dungeon select.
     *
     * @return Collection<int, array{id: int, name: string}>
     */
    public function getSelectValues(): Collection;

    /**
     * Every dungeon with its mapping versions, newest expansion first, then by name.
     *
     * @return Collection<int, Dungeon>
     */
    public function getAllWithMappingVersionsForAdminList(): Collection;

    /**
     * @param  array<int, int>          $dungeonIds
     * @return Collection<int, Dungeon>
     */
    public function getByIds(array $dungeonIds): Collection;

    /**
     * @param  array<int, int>          $zoneIds
     * @return Collection<int, Dungeon>
     */
    public function getByZoneIds(array $zoneIds): Collection;

    /**
     * Every dungeon with its mapping versions (and their dungeon) loaded.
     *
     * @return Collection<int, Dungeon>
     */
    public function getAllWithMappingVersions(): Collection;

    /**
     * Every active dungeon with its mapping versions loaded, by id.
     *
     * @return Collection<int, Dungeon>
     */
    public function getActiveWithMappingVersions(): Collection;

    /**
     * Every active dungeon of an active expansion, by id, with its expansion, floors and speedrun difficulties.
     *
     * @return Collection<int, Dungeon>
     */
    public function getActiveInActiveExpansions(?string $expansionKey = null, ?GameVersion $gameVersion = null): Collection;

    /**
     * An active dungeon of an active expansion, by key or slug.
     */
    public function findActiveInActiveExpansionByKeyOrSlug(string $keyOrSlug): ?Dungeon;
}
