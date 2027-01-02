<?php

namespace App\Repositories\Interfaces\Mapping;

use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Repositories\BaseRepositoryInterface;
use Closure;
use Illuminate\Support\Collection;

/**
 * @method MappingVersion                  create(array<string, mixed> $attributes)
 * @method MappingVersion|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method MappingVersion                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method MappingVersion                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                            save(MappingVersion $model)
 * @method bool                            update(MappingVersion $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                            delete(MappingVersion $model)
 * @method Collection<int, MappingVersion> all()
 * @method bool                            exists(array<int, string> $columns)
 */
interface MappingVersionRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * @return Collection<int, MappingVersion>
     */
    public function getAllOrderedByDungeonId(): Collection;

    /**
     * Chunks the mapping versions of which the MDT version they were imported from is unknown, passing each chunk to
     * the given callback. The callback may fill in that version. Those without a creation date are left out.
     *
     * @param Closure(Collection<int, MappingVersion>): void $callback
     */
    public function chunkWithoutMdtAddonVersion(int $chunkSize, Closure $callback): void;

    /**
     * The newest mapping version of every game version the dungeon is mapped for.
     *
     * @return Collection<int, MappingVersion>
     */
    public function getNewestPerGameVersion(int $dungeonId): Collection;

    /**
     * The mapping versions of the dungeon and game version that match what MDT ships, oldest first.
     *
     * @return Collection<int, MappingVersion>
     */
    public function getMdtSynced(Dungeon $dungeon, int $gameVersionId): Collection;

    /**
     * The newest mapping version of the dungeon and game version that matches what MDT ships.
     */
    public function findNewestMdtSynced(Dungeon $dungeon, int $gameVersionId): ?MappingVersion;

    /**
     * Inserts a mapping version without firing model events, so nothing of the previous one is cloned into it.
     *
     * @param array<string, mixed> $attributes
     */
    public function insertGetId(array $attributes): int;

    /**
     * @param array<int, string> $relations
     */
    public function findWithRelations(int $mappingVersionId, array $relations): ?MappingVersion;

    /**
     * Every mapping version, optionally only those of one dungeon.
     *
     * @param  array<int, string>              $relations
     * @return Collection<int, MappingVersion>
     */
    public function getAllWithRelations(array $relations, ?int $dungeonId = null): Collection;

    /**
     * @param  Collection<int, int>            $dungeonIds
     * @return Collection<int, MappingVersion>
     */
    public function getByDungeonIds(Collection $dungeonIds): Collection;

    /**
     * The keys of the game versions each dungeon has a mapping version for.
     *
     * @param  Collection<int, int>                $dungeonIds
     * @return Collection<int, array<int, string>> dungeon id => game version keys
     */
    public function getGameVersionKeysByDungeonId(Collection $dungeonIds): Collection;

    /**
     * The newest mapping version of every (dungeon, game version) pair whose dungeon the site shows:
     * the dungeon and its expansion are active.
     *
     * @return Collection<int, MappingVersion>
     */
    public function getNewestOfVisibleDungeons(): Collection;
}
