<?php

namespace App\Repositories\Interfaces\CombatLog;

use App\Models\CombatLog\ChallengeModeRun;
use App\Repositories\BaseRepositoryInterface;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * @method ChallengeModeRun                  create(array<string, mixed> $attributes)
 * @method ChallengeModeRun|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method ChallengeModeRun                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method ChallengeModeRun                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                              save(ChallengeModeRun $model)
 * @method bool                              update(ChallengeModeRun $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                              delete(ChallengeModeRun $model)
 * @method Collection<int, ChallengeModeRun> all()
 * @method bool                              exists(array<int, string> $columns)
 */
interface ChallengeModeRunRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * The runs belonging to any of the given dungeon routes, optionally limited to the runs made in one of the
     * given keystone leaderboard periods (weeks).
     *
     * @param  Collection<int, int>              $dungeonRouteIds
     * @param  Collection<int, int>|null         $periods
     * @return Collection<int, ChallengeModeRun>
     */
    public function getByDungeonRouteIds(Collection $dungeonRouteIds, ?Collection $periods = null): Collection;

    /**
     * The successful runs in the given dungeons that have a route and were recorded since the given moment, keyed by
     * dungeon route id. Comes without the runs' data and with only the columns the coverage page shows.
     *
     * @param  array<int, int>                   $dungeonIds
     * @return Collection<int, ChallengeModeRun>
     */
    public function getSuccessfulWithDungeonRouteSince(array $dungeonIds, CarbonInterface $since): Collection;

    /**
     * The run that was recorded last for the route.
     */
    public function findLatestByDungeonRouteId(int $dungeonRouteId): ?ChallengeModeRun;
}
