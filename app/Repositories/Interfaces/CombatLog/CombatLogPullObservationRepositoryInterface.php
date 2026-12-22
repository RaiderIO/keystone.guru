<?php

namespace App\Repositories\Interfaces\CombatLog;

use App\Models\CombatLog\CombatLogPullObservation;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * @method CombatLogPullObservation                  create(array<string, mixed> $attributes)
 * @method CombatLogPullObservation|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method CombatLogPullObservation                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method CombatLogPullObservation                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                                      save(CombatLogPullObservation $model)
 * @method bool                                      update(CombatLogPullObservation $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                                      delete(CombatLogPullObservation $model)
 * @method Collection<int, CombatLogPullObservation> all()
 * @method bool                                      exists(array<string, mixed> $columns)
 */
interface CombatLogPullObservationRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Deletes up to $limit observations created before the cutoff.
     *
     * @return int the number of deleted rows
     */
    public function deleteCreatedBefore(Carbon $cutoff, int $limit): int;

    /**
     * Inserts the rows, skipping any whose unique identity is already stored.
     *
     * @param  list<array<string, mixed>> $rows
     * @return int                        the number of inserted rows
     */
    public function insertOrIgnore(array $rows): int;

    /**
     * Every observation of the dungeon, oldest first, read in chunks.
     *
     * @return LazyCollection<int, CombatLogPullObservation>
     */
    public function lazyForDungeon(int $dungeonId): LazyCollection;

    /**
     * The run key of every Raider.IO run that has observations without a season.
     *
     * @return Collection<int, string>
     */
    public function getRaiderIORunKeysWithoutSeason(): Collection;

    /**
     * Stores the season on the observations of the given runs that have none yet.
     *
     * @param  list<string> $runKeys
     * @return int          the number of updated rows
     */
    public function setMissingSeason(array $runKeys, int $seasonId): int;
}
