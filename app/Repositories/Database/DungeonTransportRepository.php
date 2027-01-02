<?php

namespace App\Repositories\Database;

use App\Models\DungeonTransport;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Interfaces\DungeonTransportRepositoryInterface;
use Illuminate\Support\Collection;

class DungeonTransportRepository extends DatabaseRepository implements DungeonTransportRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(DungeonTransport::class);
    }

    public function unlinkTransportsLinkedTo(int $dungeonTransportId): int
    {
        return DungeonTransport::query()
            ->where('linked_dungeon_transport_id', $dungeonTransportId)
            ->update(['linked_dungeon_transport_id' => null]);
    }

    public function findByLinkKeyInMappingVersion(
        string $linkKey,
        int    $mappingVersionId,
        ?int   $excludeDungeonTransportId = null,
    ): ?DungeonTransport {
        return DungeonTransport::query()
            ->with('floor')
            ->where('mapping_version_id', $mappingVersionId)
            ->where('link_key', $linkKey)
            ->when($excludeDungeonTransportId !== null, static fn($query) => $query->whereKeyNot($excludeDungeonTransportId))
            ->orderBy('id')
            ->first();
    }

    public function getByLinkKeysInMappingVersion(array $linkKeys, int $mappingVersionId): Collection
    {
        if (empty($linkKeys)) {
            return collect();
        }

        return DungeonTransport::query()
            ->with('floor')
            ->where('mapping_version_id', $mappingVersionId)
            ->whereIn('link_key', $linkKeys)
            ->orderBy('id')
            ->get();
    }

    public function getWithTargetDungeonInMappingVersion(MappingVersion $mappingVersion): Collection
    {
        return $mappingVersion->dungeonTransports()
            ->whereNotNull('target_dungeon_id')
            ->with(['targetDungeon.mappingVersions', 'targetDungeon.floors'])
            ->get();
    }
}
