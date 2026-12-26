<?php

namespace App\Repositories\Interfaces\CombatLog;

use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * @method CombatLogNpcWorthObservation                  create(array<string, mixed> $attributes)
 * @method CombatLogNpcWorthObservation|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method CombatLogNpcWorthObservation                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method CombatLogNpcWorthObservation                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                                          save(CombatLogNpcWorthObservation $model)
 * @method bool                                          update(CombatLogNpcWorthObservation $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                                          delete(CombatLogNpcWorthObservation $model)
 * @method Collection<int, CombatLogNpcWorthObservation> all()
 * @method bool                                          exists(array<string, mixed> $columns)
 */
interface CombatLogNpcWorthObservationRepositoryInterface extends BaseRepositoryInterface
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
     * The ids of every dungeon with at least one observation.
     *
     * @return Collection<int, int>
     */
    public function getDungeonIds(): Collection;

    /**
     * One entry per combat log file and run index of the dungeon, with the highest key level and season its rows
     * recorded and the earliest run date.
     *
     * @return Collection<int, array{run_key: string, combat_log_path: string, run_index: int, key_level: int|null, season_id: int|null, run_at: Carbon|null}>
     */
    public function getRunFiles(int $dungeonId): Collection;

    /**
     * Every observation of the dungeon, oldest first, read in chunks.
     *
     * @return LazyCollection<int, CombatLogNpcWorthObservation>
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
