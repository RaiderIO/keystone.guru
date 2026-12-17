<?php

namespace App\Repositories\Interfaces\Npc;

use App\Models\Npc\NpcWorthMetric;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method NpcWorthMetric                  create(array<string, mixed> $attributes)
 * @method NpcWorthMetric|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method NpcWorthMetric                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method NpcWorthMetric                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                            save(NpcWorthMetric $model)
 * @method bool                            update(NpcWorthMetric $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                            delete(NpcWorthMetric $model)
 * @method Collection<int, NpcWorthMetric> all()
 * @method bool                            exists(array<string, mixed> $columns)
 */
interface NpcWorthMetricRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Replaces every row of the dungeon with the given rows, in one transaction.
     *
     * @param list<array<string, int|null>> $rows {@see NpcWorthMetric} attributes with season_id, without dungeon_id and timestamps
     */
    public function replaceForDungeon(int $dungeonId, array $rows): void;

    /**
     * Deletes the rows of every dungeon not in the list.
     *
     * @param  Collection<int, int> $dungeonIds
     * @return int                  the number of deleted rows
     */
    public function deleteForDungeonsNotIn(Collection $dungeonIds): int;

    /**
     * The NPC's rows of every dungeon and season with at least $minRunCount runs in their bracket, with their dungeon
     * loaded, ordered by dungeon and bracket.
     *
     * @return Collection<int, NpcWorthMetric>
     */
    public function getForNpc(int $npcId, int $minRunCount): Collection;

    /**
     * Every NPC's rows of the dungeon in the season, in the brackets with at least $minRunCount runs, ordered by bracket
     * and NPC id.
     *
     * @return Collection<int, NpcWorthMetric>
     */
    public function getForDungeon(int $dungeonId, int $seasonId, int $minRunCount): Collection;
}
