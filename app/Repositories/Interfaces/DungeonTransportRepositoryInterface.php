<?php

namespace App\Repositories\Interfaces;

use App\Models\DungeonTransport;
use App\Models\Mapping\MappingVersion;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method DungeonTransport                  create(array<string, mixed> $attributes)
 * @method DungeonTransport|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method DungeonTransport                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method DungeonTransport                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                              save(DungeonTransport $model)
 * @method bool                              update(DungeonTransport $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                              delete(DungeonTransport $model)
 * @method Collection<int, DungeonTransport> all()
 * @method bool                              exists(array<int, string> $columns)
 */
interface DungeonTransportRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Clears the link of every transport that points at the given transport.
     *
     * @return int The number of transports that were unlinked.
     */
    public function unlinkTransportsLinkedTo(int $dungeonTransportId): int;

    /**
     * The transport in the mapping version that carries the link key, with its floor; the lowest id when several do.
     */
    public function findByLinkKeyInMappingVersion(
        string $linkKey,
        int    $mappingVersionId,
        ?int   $excludeDungeonTransportId = null,
    ): ?DungeonTransport;

    /**
     * Every transport in the mapping version that carries one of the link keys, with its floor, ordered by id.
     *
     * @param  array<int, string>                $linkKeys
     * @return Collection<int, DungeonTransport>
     */
    public function getByLinkKeysInMappingVersion(array $linkKeys, int $mappingVersionId): Collection;

    /**
     * The transports in the mapping version that lead to another dungeon, each with that dungeon, its mapping
     * versions and its floors.
     *
     * @return Collection<int, DungeonTransport>
     */
    public function getWithTargetDungeonInMappingVersion(MappingVersion $mappingVersion): Collection;
}
