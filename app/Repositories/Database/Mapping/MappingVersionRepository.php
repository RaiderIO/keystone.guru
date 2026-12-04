<?php

namespace App\Repositories\Database\Mapping;

use App\Models\Mapping\MappingVersion;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Mapping\MappingVersionRepositoryInterface;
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

    public function getMaxId(): ?int
    {
        $maxId = MappingVersion::query()->max('id');

        return $maxId === null ? null : (int)$maxId;
    }

    /**
     * {@inheritDoc}
     */
    public function getInIdRange(int $afterId, int $upToId): Collection
    {
        return MappingVersion::query()
            ->without('gameVersion')
            ->where('id', '>', $afterId)
            ->where('id', '<=', $upToId)
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    /**
     * {@inheritDoc}
     */
    public function getGameVersionIdsByDungeonIdUpToId(array $dungeonIds, int $upToId): array
    {
        if ($dungeonIds === []) {
            return [];
        }

        $result = [];
        foreach (MappingVersion::query()
            ->whereIn('dungeon_id', $dungeonIds)
            ->where('id', '<=', $upToId)
            ->distinct()
            ->toBase()
            ->get(['dungeon_id', 'game_version_id']) as $row) {
            $result[(int)$row->dungeon_id][] = (int)$row->game_version_id;
        }

        return $result;
    }
}
