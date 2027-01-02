<?php

namespace App\Repositories\Database\Npc;

use App\Models\Dungeon;
use App\Models\Npc\NpcDungeon;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Npc\NpcDungeonRepositoryInterface;
use Illuminate\Support\Collection;

class NpcDungeonRepository extends DatabaseRepository implements NpcDungeonRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(NpcDungeon::class);
    }

    /**
     * @return Collection<int, int>
     */
    public function getNpcIdsByDungeon(Dungeon $dungeon): Collection
    {
        return NpcDungeon::query()
            ->where('dungeon_id', $dungeon->id)
            ->pluck('npc_id');
    }

    public function findOtherDungeonWithMostNpcs(Dungeon $dungeon, array $npcIds): ?NpcDungeon
    {
        return NpcDungeon::query()
            ->selectRaw('dungeon_id, COUNT(*) AS npc_count')
            ->whereIn('npc_id', $npcIds)
            ->whereNot('dungeon_id', $dungeon->id)
            ->groupBy('dungeon_id')
            ->orderByDesc('npc_count')
            ->first();
    }

    public function firstOrCreateLink(int $npcId, int $dungeonId): NpcDungeon
    {
        return NpcDungeon::firstOrCreate([
            'npc_id'     => $npcId,
            'dungeon_id' => $dungeonId,
        ]);
    }
}
