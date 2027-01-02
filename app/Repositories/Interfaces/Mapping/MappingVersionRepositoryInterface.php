<?php

namespace App\Repositories\Interfaces\Mapping;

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
