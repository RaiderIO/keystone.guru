<?php

namespace App\Service\Team;

use App\Logic\Structs\KeyLevelRange;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Season;
use App\Models\Team;
use App\Models\Team\TeamAgreedRoute;
use App\Models\Team\TeamLineup;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\Team\TeamAgreedRouteRepositoryInterface;
use App\Repositories\Interfaces\Team\TeamLineupRepositoryInterface;
use App\Repositories\Interfaces\TeamRepositoryInterface;
use App\Service\Team\Dtos\TeamAgreedRouteCoverage;
use App\Service\Team\Enums\TeamAgreedRouteRefusal;
use App\Service\Team\Exceptions\TeamAgreedRouteGoneException;
use App\Service\Team\Exceptions\TeamAgreedRouteRefusedException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TeamAgreedRouteService implements TeamAgreedRouteServiceInterface
{
    public function __construct(
        private readonly TeamRepositoryInterface            $teamRepository,
        private readonly TeamLineupRepositoryInterface      $teamLineupRepository,
        private readonly TeamAgreedRouteRepositoryInterface $teamAgreedRouteRepository,
        private readonly DungeonRouteRepositoryInterface    $dungeonRouteRepository,
    ) {
    }

    public function find(Team $team, ?TeamLineup $lineup, int $dungeonId, int $keyLevel): ?TeamAgreedRouteCoverage
    {
        return $this->getCoverage($team, $lineup, [$dungeonId])
            ->get($dungeonId)
            ?->first(static fn(TeamAgreedRouteCoverage $coverage): bool => $coverage->levels->contains($keyLevel));
    }

    /**
     * {@inheritDoc}
     */
    public function getCoverage(Team $team, ?TeamLineup $lineup, array $dungeonIds): Collection
    {
        $agreedRoutesByDungeonId = $this->teamAgreedRouteRepository
            ->getOpenToTeam($team->id, $lineup?->id, $dungeonIds)
            ->groupBy('dungeon_id');

        return collect($dungeonIds)->mapWithKeys(fn(int $dungeonId): array => [
            $dungeonId => $this->getDungeonCoverage($agreedRoutesByDungeonId->get($dungeonId, collect())),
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
    ): ?TeamAgreedRouteRefusal {
        if ($dungeonRoute->team_id !== $team->id) {
            return TeamAgreedRouteRefusal::RouteNotInTeam;
        }

        if (!in_array($dungeonRoute->published_state_id, DungeonRoute::OPEN_TO_TEAM_PUBLISHED_STATE_IDS, true)) {
            return TeamAgreedRouteRefusal::RouteNotOpenToTeam;
        }

        if ($season === null || !$season->seasonDungeons()->where('dungeon_id', $dungeonRoute->dungeon_id)->exists()) {
            return TeamAgreedRouteRefusal::DungeonNotInSeason;
        }

        if ($lineup !== null && $lineup->team_id !== $team->id) {
            return TeamAgreedRouteRefusal::LineupNotInTeam;
        }

        if ($levels->min > $levels->max || $levels->min < $season->key_level_min || $levels->max > $season->key_level_max) {
            return TeamAgreedRouteRefusal::LevelsNotInSeason;
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function agree(
        Team             $team,
        DungeonRoute     $dungeonRoute,
        ?Season          $season,
        ?TeamLineup      $lineup,
        KeyLevelRange    $levels,
        ?TeamAgreedRoute $replaces = null,
        ?array           $seenLevels = null,
    ): TeamAgreedRoute {
        return DB::transaction(function () use ($team, $dungeonRoute, $season, $lineup, $levels, $replaces, $seenLevels): TeamAgreedRoute {
            // Two moderators agreeing at once take turns here: no index can refuse overlapping ranges, and without this
            // they deadlock on the gap between rows that do not exist yet
            $this->teamRepository->lockForUpdate($team);

            // Held, so that a route leaving the team right now waits and then deletes what is written here
            $this->dungeonRouteRepository->lockForUpdate($dungeonRoute);
            $lockedDungeonRoute = $this->dungeonRouteRepository->find($dungeonRoute->id) ??
                throw new TeamAgreedRouteRefusedException(TeamAgreedRouteRefusal::RouteNotInTeam);

            $lockedLineup = $lineup === null ? null : ($this->teamLineupRepository->findByTeamIdForUpdate($team->id, $lineup->id) ??
                throw new TeamAgreedRouteRefusedException(TeamAgreedRouteRefusal::LineupNotInTeam));

            $refusal = $this->getRefusal($team, $lockedDungeonRoute, $season, $lockedLineup, $levels);
            if ($refusal !== null) {
                throw new TeamAgreedRouteRefusedException($refusal);
            }

            if ($seenLevels !== null) {
                $this->assertSeen($seenLevels, $this->teamAgreedRouteRepository
                    ->getOverlappingForUpdate($team->id, $lockedLineup?->id, $lockedDungeonRoute->dungeon_id, $levels)
                    ->concat($replaces === null ? [] : $team->agreedRoutes()->whereKey($replaces->id)->get()));
            }

            if ($replaces !== null && $team->agreedRoutes()->whereKey($replaces->id)->delete() === 0) {
                throw new TeamAgreedRouteGoneException();
            }

            $this->clearLevels($team->id, $lockedLineup?->id, $lockedDungeonRoute->dungeon_id, $levels);

            return $this->teamAgreedRouteRepository->create([
                'team_id'          => $team->id,
                'team_lineup_id'   => $lockedLineup?->id,
                'dungeon_id'       => $lockedDungeonRoute->dungeon_id,
                'dungeon_route_id' => $lockedDungeonRoute->id,
                'level_min'        => $levels->min,
                'level_max'        => $levels->max,
            ]);
        }, 3);
    }

    public function remove(TeamAgreedRoute $agreedRoute): void
    {
        $this->teamAgreedRouteRepository->delete($agreedRoute);
    }

    /**
     * @param array<int, KeyLevelRange>        $seenLevels
     * @param Collection<int, TeamAgreedRoute> $agreedRoutes About to be changed
     *
     * @throws TeamAgreedRouteGoneException
     */
    private function assertSeen(array $seenLevels, Collection $agreedRoutes): void
    {
        foreach ($agreedRoutes as $agreedRoute) {
            if (!$agreedRoute->getKeyLevelRange()->equals($seenLevels[$agreedRoute->id] ?? null)) {
                throw new TeamAgreedRouteGoneException();
            }
        }
    }

    /**
     * Must be called in a transaction that holds the team's row lock.
     */
    private function clearLevels(int $teamId, ?int $teamLineupId, int $dungeonId, KeyLevelRange $levels): void
    {
        foreach ($this->teamAgreedRouteRepository->getOverlappingForUpdate($teamId, $teamLineupId, $dungeonId, $levels) as $agreedRoute) {
            $remainingLevels = $agreedRoute->getKeyLevelRange()->subtract($levels);

            if ($remainingLevels === []) {
                $agreedRoute->delete();

                continue;
            }

            foreach ($remainingLevels as $index => $remaining) {
                // The first part keeps the row, a second one is there only when the range was split
                ($index === 0 ? $agreedRoute : $agreedRoute->replicate())
                    ->fill(['level_min' => $remaining->min, 'level_max' => $remaining->max])
                    ->save();
            }
        }
    }

    /**
     * @param  Collection<int, TeamAgreedRoute>         $agreedRoutes Of one dungeon: the team's defaults and at most one lineup's own
     * @return Collection<int, TeamAgreedRouteCoverage>
     */
    private function getDungeonCoverage(Collection $agreedRoutes): Collection
    {
        [$defaults, $own] = $agreedRoutes->partition(static fn(TeamAgreedRoute $agreedRoute): bool => $agreedRoute->isTeamDefault());

        $result = $own->map(static fn(TeamAgreedRoute $agreedRoute): TeamAgreedRouteCoverage => new TeamAgreedRouteCoverage(
            $agreedRoute->getKeyLevelRange(),
            $agreedRoute,
        ))->values();

        foreach ($defaults as $default) {
            $levels = [$default->getKeyLevelRange()];
            foreach ($own as $agreedRoute) {
                $levels = array_merge(...array_map(
                    static fn(KeyLevelRange $range): array => $range->subtract($agreedRoute->getKeyLevelRange()),
                    $levels,
                ));
            }

            foreach ($levels as $range) {
                $result->push(new TeamAgreedRouteCoverage($range, $default));
            }
        }

        return $result->sortBy(static fn(TeamAgreedRouteCoverage $coverage): int => $coverage->levels->min)->values();
    }
}
