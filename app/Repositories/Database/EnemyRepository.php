<?php

namespace App\Repositories\Database;

use App\Models\Enemies\EnemySeasonalType;
use App\Models\Enemy;
use App\Models\Mapping\MapObjectTeeming;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\NpcClassification;
use App\Repositories\Interfaces\EnemyRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use stdClass;

class EnemyRepository extends DatabaseRepository implements EnemyRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(Enemy::class);
    }
    /**
     * @return Collection<int, Enemy>
     */
    public function getAvailableEnemiesForDungeonRouteBuilder(MappingVersion $mappingVersion): Collection
    {
        return $mappingVersion->enemies()->with([
            'floor',
            'floor.dungeon',
            'enemyPack',
            'enemyPatrol',
            'mappingVersion',
            'npc',
        ])->where(function (Builder $builder) {
            $builder->whereNull('seasonal_type')
                ->orWhereNot('seasonal_type', EnemySeasonalType::MdtPlaceholder);
        })->get()
            ->each(static function (Enemy $enemy) {
                // Ensure that the kill priority is 0 if it wasn't set
                $enemy->kill_priority ??= 0;
            })
            ->sortBy(static fn(Enemy $enemy) => $enemy->enemy_patrol_id ?? 0)
            ->keyBy('id');
    }

    public function updateNpcId(int $oldNpcId, int $newNpcId): int
    {
        return Enemy::where('npc_id', $oldNpcId)->update(['npc_id' => $newNpcId]);
    }

    public function hasDungeonDifficultyEnemies(MappingVersion $mappingVersion): bool
    {
        return $mappingVersion->enemies()->whereNotNull('dungeon_difficulty')->exists();
    }

    /**
     * @param  array<int, int>                  $mappingVersionIds
     * @return Collection<int, array<int, int>>
     */
    public function getBossNpcIdsPerMappingVersion(array $mappingVersionIds): Collection
    {
        if ($mappingVersionIds === []) {
            return collect();
        }

        /** @var array<int, array<int, int>> $bossNpcIdsPerMappingVersion */
        $bossNpcIdsPerMappingVersion = [];

        $enemies = Enemy::query()
            ->whereIn('mapping_version_id', $mappingVersionIds)
            ->where(static function (Builder $builder) {
                $builder->whereNull('seasonal_type')
                    ->orWhereNot('seasonal_type', EnemySeasonalType::MdtPlaceholder);
            })
            ->whereHas('npc', static function (Builder $builder) {
                $builder->whereIn('classification_id', [
                    NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_BOSS],
                    NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_FINAL_BOSS],
                ]);
            })
            ->distinct()
            ->get(['mapping_version_id', 'npc_id']);

        foreach ($enemies as $enemy) {
            /** @var Enemy $enemy */
            if ($enemy->npc_id === null) {
                continue;
            }

            $bossNpcIdsPerMappingVersion[$enemy->mapping_version_id][$enemy->npc_id] = $enemy->npc_id;
        }

        /** @var Collection<int, array<int, int>> $result */
        $result = collect($bossNpcIdsPerMappingVersion)->map(static fn(array $npcIds): array => array_values($npcIds));

        return $result;
    }

    public function getAssignmentCountsPerMappingVersion(Collection $mappingVersionIds): Collection
    {
        /** @var Collection<int, array{total: int, without_npc: int, only_visible_teeming: int}> $result */
        $result = Enemy::query()
            ->whereIn('enemies.mapping_version_id', $mappingVersionIds)
            ->whereHas('floor.dungeon.mappingVersions', static fn(Builder $mappingVersionQuery) => $mappingVersionQuery
                ->whereColumn('mapping_versions.id', 'enemies.mapping_version_id'))
            ->toBase()
            ->selectRaw(
                'enemies.mapping_version_id, COUNT(*) AS total, COUNT(*) - COUNT(enemies.npc_id) AS without_npc, COUNT(IF(enemies.teeming = ?, 1, NULL)) AS only_visible_teeming',
                [MapObjectTeeming::Visible->value],
            )
            ->groupBy('enemies.mapping_version_id')
            ->get()
            ->mapWithKeys(static fn(stdClass $row) => [
                (int)$row->mapping_version_id => [
                    'total'                => (int)$row->total,
                    'without_npc'          => (int)$row->without_npc,
                    'only_visible_teeming' => (int)$row->only_visible_teeming,
                ],
            ]);

        return $result;
    }
}
