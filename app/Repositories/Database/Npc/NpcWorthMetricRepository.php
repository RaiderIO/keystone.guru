<?php

namespace App\Repositories\Database\Npc;

use App\Models\Npc\NpcWorthMetric;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Npc\NpcWorthMetricRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class NpcWorthMetricRepository extends DatabaseRepository implements NpcWorthMetricRepositoryInterface
{
    private const int INSERT_CHUNK_SIZE = 500;

    public function __construct()
    {
        parent::__construct(NpcWorthMetric::class);
    }

    public function replaceForDungeon(int $dungeonId, array $rows): void
    {
        $now = Carbon::now();

        NpcWorthMetric::query()->getConnection()->transaction(static function () use ($dungeonId, $rows, $now) {
            NpcWorthMetric::query()
                ->where('dungeon_id', $dungeonId)
                ->toBase()
                ->delete();

            foreach (array_chunk($rows, self::INSERT_CHUNK_SIZE) as $chunk) {
                NpcWorthMetric::query()->insert(array_map(static fn(array $row) => array_merge($row, [
                    'dungeon_id' => $dungeonId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]), $chunk));
            }
        }, 3);
    }

    public function deleteForDungeonsNotIn(Collection $dungeonIds): int
    {
        return NpcWorthMetric::query()
            ->whereNotIn('dungeon_id', $dungeonIds->all())
            ->toBase()
            ->delete();
    }

    public function getForNpc(int $npcId, int $minRunCount): Collection
    {
        return NpcWorthMetric::query()
            ->with('dungeon')
            ->where('npc_id', $npcId)
            ->where('run_count', '>=', $minRunCount)
            ->orderBy('dungeon_id')
            ->orderBy('key_level_min')
            ->get();
    }

    public function getForDungeon(int $dungeonId, int $seasonId, int $minRunCount): Collection
    {
        return NpcWorthMetric::query()
            ->where('dungeon_id', $dungeonId)
            ->where('season_id', $seasonId)
            ->where('run_count', '>=', $minRunCount)
            ->orderBy('key_level_min')
            ->orderBy('npc_id')
            ->get();
    }
}
