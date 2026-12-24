<?php

namespace App\Repositories\Interfaces;

use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\Season;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @method Season                  create(array<string, mixed> $attributes)
 * @method Season|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method Season                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method Season                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                    save(Season $model)
 * @method bool                    update(Season $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                    delete(Season $model)
 * @method Collection<int, Season> all()
 * @method bool                    exists(array<int, string> $columns)
 */
interface SeasonRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * The active seasons of an expansion, newest first.
     *
     * @return Collection<int, Season>
     */
    public function getActiveSeasonsForExpansion(Expansion $expansion): Collection;

    public function getMostRecentSeasonForDungeon(Dungeon $dungeon): ?Season;

    /**
     * The next of the dungeon's seasons to start, when one starts within three years.
     */
    public function getUpcomingSeasonForDungeon(Dungeon $dungeon): ?Season;

    /**
     * The dungeon's seasons that have started, newest first.
     *
     * @param  Carbon|null             $startedFrom Leaves out the seasons that started before it
     * @return Collection<int, Season>
     */
    public function getStartedSeasonsForDungeon(Dungeon $dungeon, ?Carbon $startedFrom = null): Collection;

    /**
     * The first of the dungeon's seasons to start after the given one, whether or not it has started yet.
     */
    public function getNextSeasonForDungeon(Dungeon $dungeon, Season $season): ?Season;

    /**
     * Per dungeon, the season a new route for it is created in: the next of its seasons to start, else the one that
     * started most recently.
     *
     * @param  Collection<int, int>    $dungeonIds
     * @return Collection<int, Season> Keyed by dungeon ID
     */
    public function getNewestSeasonsForDungeons(Collection $dungeonIds): Collection;

    /**
     * @param  Collection<int, int>    $seasonIds
     * @return Collection<int, Season> Keyed by season ID
     */
    public function getSeasonsByIds(Collection $seasonIds): Collection;

    /**
     * The season with the id, only when it belongs to the expansion.
     */
    public function findForExpansion(int $expansionId, int $seasonId): ?Season;

    /**
     * The seasons of the active expansions with their expansion, dungeons and affix groups, ordered by id.
     *
     * @return Collection<int, Season>
     */
    public function getInActiveExpansionsWithDungeonsAndAffixGroups(): Collection;
}
