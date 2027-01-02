<?php

namespace App\Repositories\Database\Npc;

use App\Models\Dungeon;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcDungeon;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Npc\NpcDungeonRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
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

    public function firstOrCreateLink(int $npcId, int $dungeonId): NpcDungeon
    {
        return NpcDungeon::firstOrCreate([
            'npc_id'     => $npcId,
            'dungeon_id' => $dungeonId,
        ]);
    }

    public function getNonBossNpcCounts(): Collection
    {
        return $this->countNpcsPerDungeon(
            NpcDungeon::query()->whereHas('npc', $this->whereNotBoss(...)),
        );
    }

    public function getNonBossNpcCountsWithoutEnemyForces(): Collection
    {
        return $this->countNpcsPerDungeon(
            NpcDungeon::query()->whereHas('npc', fn(Builder $npcQuery) => $this->whereNotBoss($npcQuery)
                ->where(static fn(Builder $enemyForcesQuery) => $enemyForcesQuery
                    ->whereDoesntHave('npcEnemyForces')
                    ->orWhereHas('npcEnemyForces', static fn(Builder $newestQuery) => $newestQuery
                        ->where('npc_enemy_forces.enemy_forces', '<', 0)
                        ->whereNotExists(static fn(QueryBuilder $newerQuery) => $newerQuery
                            ->from('npc_enemy_forces', 'newer_npc_enemy_forces')
                            ->whereColumn('newer_npc_enemy_forces.npc_id', 'npc_enemy_forces.npc_id')
                            ->whereColumn('newer_npc_enemy_forces.mapping_version_id', '>', 'npc_enemy_forces.mapping_version_id'))))),
        );
    }

    /**
     * @param  Builder<Npc> $npcQuery
     * @return Builder<Npc>
     */
    private function whereNotBoss(Builder $npcQuery): Builder
    {
        return $npcQuery->where('npcs.classification_id', '<', NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_BOSS]);
    }

    /**
     * @param  Builder<NpcDungeon>  $query
     * @return Collection<int, int> dungeon id => count
     */
    private function countNpcsPerDungeon(Builder $query): Collection
    {
        // Distinct: nothing in the database stops the same NPC from being linked to a dungeon twice
        return $query->toBase()
            ->selectRaw('npc_dungeons.dungeon_id, COUNT(DISTINCT npc_dungeons.npc_id) AS npc_count')
            ->groupBy('npc_dungeons.dungeon_id')
            ->pluck('npc_count', 'dungeon_id')
            ->map(static fn(mixed $npcCount): int => (int)$npcCount);
    }
}
