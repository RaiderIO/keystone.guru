<?php

namespace App\Service\Team;

use App\Logic\Structs\KeyLevelRange;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Season;
use App\Models\Team;
use App\Models\Team\TeamAssignedRoute;
use App\Models\Team\TeamLineup;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\Team\TeamAssignedRouteRepositoryInterface;
use App\Repositories\Interfaces\Team\TeamLineupRepositoryInterface;
use App\Repositories\Interfaces\TeamRepositoryInterface;
use App\Service\Team\Dtos\TeamAssignedRouteCopyResult;
use App\Service\Team\Dtos\TeamAssignedRouteCoverage;
use App\Service\Team\Enums\TeamAssignedRouteRefusal;
use App\Service\Team\Exceptions\TeamAssignedRouteGoneException;
use App\Service\Team\Exceptions\TeamAssignedRouteRefusedException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TeamAssignedRouteService implements TeamAssignedRouteServiceInterface
{
    public function __construct(
        private readonly TeamRepositoryInterface              $teamRepository,
        private readonly TeamLineupRepositoryInterface        $teamLineupRepository,
        private readonly TeamAssignedRouteRepositoryInterface $teamAssignedRouteRepository,
        private readonly DungeonRouteRepositoryInterface      $dungeonRouteRepository,
    ) {
    }

    public function find(Team $team, ?TeamLineup $lineup, int $dungeonId, int $keyLevel): ?TeamAssignedRouteCoverage
    {
        return $this->getCoverage($team, $lineup, [$dungeonId])
            ->get($dungeonId)
            ?->first(static fn(TeamAssignedRouteCoverage $coverage): bool => $coverage->levels->contains($keyLevel));
    }

    /**
     * {@inheritDoc}
     */
    public function getCoverage(Team $team, ?TeamLineup $lineup, array $dungeonIds): Collection
    {
        $assignedRoutesByDungeonId = $this->teamAssignedRouteRepository
            ->getOpenToTeam($team->id, $lineup?->id, $dungeonIds)
            ->groupBy('dungeon_id');

        return collect($dungeonIds)->mapWithKeys(fn(int $dungeonId): array => [
            $dungeonId => $this->getDungeonCoverage($assignedRoutesByDungeonId->get($dungeonId, collect())),
        ]);
    }

    public function getDefaultLevels(DungeonRoute $dungeonRoute, Season $season): KeyLevelRange
    {
        return new KeyLevelRange(
            max($dungeonRoute->level_min ?? $season->key_level_min, $season->key_level_min),
            min($dungeonRoute->level_max ?? $season->key_level_max, $season->key_level_max),
        );
    }

    public function getRefusal(
        Team          $team,
        DungeonRoute  $dungeonRoute,
        ?Season       $season,
        ?TeamLineup   $lineup,
        KeyLevelRange $levels,
    ): ?TeamAssignedRouteRefusal {
        if ($dungeonRoute->team_id !== $team->id) {
            return TeamAssignedRouteRefusal::RouteNotInTeam;
        }

        if (!in_array($dungeonRoute->published_state_id, DungeonRoute::OPEN_TO_TEAM_PUBLISHED_STATE_IDS, true)) {
            return TeamAssignedRouteRefusal::RouteNotOpenToTeam;
        }

        if ($season === null || !$season->loadMissing('seasonDungeons')->seasonDungeons->contains('dungeon_id', $dungeonRoute->dungeon_id)) {
            return TeamAssignedRouteRefusal::DungeonNotInSeason;
        }

        if ($lineup !== null && $lineup->team_id !== $team->id) {
            return TeamAssignedRouteRefusal::LineupNotInTeam;
        }

        if ($levels->min > $levels->max || $levels->min < $season->key_level_min || $levels->max > $season->key_level_max) {
            return TeamAssignedRouteRefusal::LevelsNotInSeason;
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function assign(
        Team               $team,
        DungeonRoute       $dungeonRoute,
        ?Season            $season,
        ?TeamLineup        $lineup,
        KeyLevelRange      $levels,
        ?TeamAssignedRoute $replaces = null,
        ?array             $seenLevels = null,
    ): TeamAssignedRoute {
        return DB::transaction(function () use ($team, $dungeonRoute, $season, $lineup, $levels, $replaces, $seenLevels): TeamAssignedRoute {
            // Two moderators assigning at once take turns here: no index can refuse overlapping ranges, and without this
            // they deadlock on the gap between rows that do not exist yet
            $this->teamRepository->lockForUpdate($team);

            // Held, so that a route leaving the team right now waits and then deletes what is written here
            $this->dungeonRouteRepository->lockForUpdate($dungeonRoute);
            $lockedDungeonRoute = $this->dungeonRouteRepository->find($dungeonRoute->id) ??
                throw new TeamAssignedRouteRefusedException(TeamAssignedRouteRefusal::RouteNotInTeam);

            $lockedLineup = $lineup === null ? null : ($this->teamLineupRepository->findByTeamIdForUpdate($team->id, $lineup->id) ??
                throw new TeamAssignedRouteRefusedException(TeamAssignedRouteRefusal::LineupNotInTeam));

            $refusal = $this->getRefusal($team, $lockedDungeonRoute, $season, $lockedLineup, $levels);
            if ($refusal !== null) {
                throw new TeamAssignedRouteRefusedException($refusal);
            }

            if ($seenLevels !== null) {
                $this->assertSeen($seenLevels, $this->teamAssignedRouteRepository
                    ->getOverlappingForUpdate($team->id, $lockedLineup?->id, $lockedDungeonRoute->dungeon_id, $levels)
                    ->concat($replaces === null ? [] : $team->assignedRoutes()->whereKey($replaces->id)->get()));
            }

            if ($replaces !== null && $team->assignedRoutes()->whereKey($replaces->id)->delete() === 0) {
                throw new TeamAssignedRouteGoneException();
            }

            $this->clearLevels($team->id, $lockedLineup?->id, $lockedDungeonRoute->dungeon_id, $levels);

            return $this->teamAssignedRouteRepository->create([
                'team_id'          => $team->id,
                'team_lineup_id'   => $lockedLineup?->id,
                'dungeon_id'       => $lockedDungeonRoute->dungeon_id,
                'dungeon_route_id' => $lockedDungeonRoute->id,
                'level_min'        => $levels->min,
                'level_max'        => $levels->max,
            ]);
        }, 3);
    }

    /**
     * {@inheritDoc}
     */
    public function getCopyableCounts(Team $team, ?Season $season): Collection
    {
        return $this->teamAssignedRouteRepository->getOwnOfLineups($team->id)
            ->filter(fn(TeamAssignedRoute $assignedRoute): bool => $this->getCopyableLevels($team, $assignedRoute, $assignedRoute->dungeonRoute, $season) !== null)
            ->countBy('team_lineup_id');
    }

    public function copyToLineup(Team $team, TeamLineup $source, TeamLineup $target, ?Season $season): TeamAssignedRouteCopyResult
    {
        return DB::transaction(function () use ($team, $source, $target, $season): TeamAssignedRouteCopyResult {
            $this->teamRepository->lockForUpdate($team);

            foreach ([$source, $target] as $lineup) {
                if ($this->teamLineupRepository->findByTeamIdForUpdate($team->id, $lineup->id) === null) {
                    throw new TeamAssignedRouteRefusedException(TeamAssignedRouteRefusal::LineupNotInTeam);
                }
            }

            $assignedRoutes = $this->teamAssignedRouteRepository->getOwnOfLineups($team->id, $source->id);
            // Held, so that a route leaving the team right now waits and then deletes its copy as well
            $dungeonRoutes = $this->dungeonRouteRepository->getByIdsForUpdate($assignedRoutes->pluck('dungeon_route_id')->unique()->values()->all());

            $copiedCount = 0;
            foreach ($assignedRoutes as $assignedRoute) {
                $levels = $this->getCopyableLevels($team, $assignedRoute, $dungeonRoutes->get($assignedRoute->dungeon_route_id), $season);
                if ($levels === null) {
                    continue;
                }

                $this->clearLevels($team->id, $target->id, $assignedRoute->dungeon_id, $levels);
                $this->teamAssignedRouteRepository->create([
                    'team_id'          => $team->id,
                    'team_lineup_id'   => $target->id,
                    'dungeon_id'       => $assignedRoute->dungeon_id,
                    'dungeon_route_id' => $assignedRoute->dungeon_route_id,
                    'level_min'        => $levels->min,
                    'level_max'        => $levels->max,
                ]);
                $copiedCount++;
            }

            return new TeamAssignedRouteCopyResult($copiedCount, $assignedRoutes->count() - $copiedCount);
        }, 3);
    }

    public function remove(TeamAssignedRoute $assignedRoute): void
    {
        $this->teamAssignedRouteRepository->delete($assignedRoute);
    }

    /**
     * The levels another lineup could assign this route to, null when the team cannot assign it (any more).
     *
     * @param DungeonRoute|null $dungeonRoute The route as it is now, null when it was deleted
     */
    private function getCopyableLevels(Team $team, TeamAssignedRoute $assignedRoute, ?DungeonRoute $dungeonRoute, ?Season $season): ?KeyLevelRange
    {
        $levels = $season === null ? null : $assignedRoute->getKeyLevelRange()->intersect($season->getKeyLevelRange());
        if ($levels === null || $dungeonRoute === null || $dungeonRoute->dungeon_id !== $assignedRoute->dungeon_id) {
            return null;
        }

        return $this->getRefusal($team, $dungeonRoute, $season, null, $levels) === null ? $levels : null;
    }

    /**
     * @param array<int, KeyLevelRange>          $seenLevels
     * @param Collection<int, TeamAssignedRoute> $assignedRoutes About to be changed
     *
     * @throws TeamAssignedRouteGoneException
     */
    private function assertSeen(array $seenLevels, Collection $assignedRoutes): void
    {
        foreach ($assignedRoutes as $assignedRoute) {
            if (!$assignedRoute->getKeyLevelRange()->equals($seenLevels[$assignedRoute->id] ?? null)) {
                throw new TeamAssignedRouteGoneException();
            }
        }
    }

    /**
     * Must be called in a transaction that holds the team's row lock.
     */
    private function clearLevels(int $teamId, ?int $teamLineupId, int $dungeonId, KeyLevelRange $levels): void
    {
        foreach ($this->teamAssignedRouteRepository->getOverlappingForUpdate($teamId, $teamLineupId, $dungeonId, $levels) as $assignedRoute) {
            $remainingLevels = $assignedRoute->getKeyLevelRange()->subtract($levels);

            if ($remainingLevels === []) {
                $assignedRoute->delete();

                continue;
            }

            foreach ($remainingLevels as $index => $remaining) {
                // The first part keeps the row, a second one is there only when the range was split
                ($index === 0 ? $assignedRoute : $assignedRoute->replicate())
                    ->fill(['level_min' => $remaining->min, 'level_max' => $remaining->max])
                    ->save();
            }
        }
    }

    /**
     * @param  Collection<int, TeamAssignedRoute>         $assignedRoutes Of one dungeon: the team's defaults and at most one lineup's own
     * @return Collection<int, TeamAssignedRouteCoverage>
     */
    private function getDungeonCoverage(Collection $assignedRoutes): Collection
    {
        [$defaults, $own] = $assignedRoutes->partition(static fn(TeamAssignedRoute $assignedRoute): bool => $assignedRoute->isTeamDefault());

        $result = $own->map(static fn(TeamAssignedRoute $assignedRoute): TeamAssignedRouteCoverage => new TeamAssignedRouteCoverage(
            $assignedRoute->getKeyLevelRange(),
            $assignedRoute,
        ))->values();

        foreach ($defaults as $default) {
            $levels = [$default->getKeyLevelRange()];
            foreach ($own as $assignedRoute) {
                $levels = array_merge(...array_map(
                    static fn(KeyLevelRange $range): array => $range->subtract($assignedRoute->getKeyLevelRange()),
                    $levels,
                ));
            }

            foreach ($levels as $range) {
                $result->push(new TeamAssignedRouteCoverage($range, $default));
            }
        }

        return $result->sortBy(static fn(TeamAssignedRouteCoverage $coverage): int => $coverage->levels->min)->values();
    }
}
