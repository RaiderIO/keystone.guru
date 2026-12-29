<?php

namespace App\Service\Team\Dtos;

use App\Logic\Structs\KeyLevelRange;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Season;
use App\Models\Team\TeamAssignedRoute;
use App\Models\Team\TeamLineup;
use App\Service\DungeonRoute\Dtos\KeyLevelCoverageRow;
use App\Service\DungeonRoute\Dtos\KeyLevelCoverageSegment;
use App\Service\Team\Enums\TeamOverviewNotice;
use Illuminate\Support\Collection;

/**
 * Which route a team runs in one dungeon at one key level, with everything there is to choose from.
 */
readonly class TeamOverview
{
    /**
     * @param Collection<int, int>                                        $dungeonRouteCounts By dungeon id: the team's routes for it. Of every dungeon that has any, in or out of the season
     * @param Collection<int, TeamLineup>                                 $lineups
     * @param TeamLineup|null                                             $lineup             Null when the team has no lineups
     * @param Collection<int, Dungeon>                                    $dungeons           Of the season
     * @param Collection<int, Collection<int, TeamAssignedRouteCoverage>> $coverage           By dungeon id, for $lineup
     * @param Collection<int, DungeonRoute>                               $dungeonRoutes      Every route of the team for $dungeon, the assigned ones first
     * @param Collection<int, KeyLevelRange>                              $proposedLevels     By route id: the levels to assign each of $dungeonRoutes to, unless a moderator changes them
     * @param Collection<int, TeamAssignedRoute>                          $assignedRoutes     What assigning a route to any of $dungeons can change, unpublished routes included
     * @param Collection<int, TeamAssignedRouteContinuation>              $continuations      By assigned route id: what the user can do about those of $dungeon that are from an earlier season
     * @param array<int, TeamOverviewNotice>                              $notices
     * @param bool                                                        $isStarting         The team has routes, but no assigned route at all: not for any lineup, dungeon or season
     */
    public function __construct(
        public Season      $season,
        public Collection  $dungeonRouteCounts,
        public Collection  $lineups,
        public ?TeamLineup $lineup,
        public Collection  $dungeons,
        public Dungeon     $dungeon,
        public int         $keyLevel,
        public Collection  $coverage,
        public Collection  $dungeonRoutes,
        public Collection  $proposedLevels,
        public Collection  $assignedRoutes,
        public Collection  $continuations,
        public array       $notices,
        public bool        $isStarting,
    ) {
    }

    public function getTeamDungeonRouteCount(): int
    {
        return (int)$this->dungeonRouteCounts->sum();
    }

    /**
     * With a single lineup there is nothing to choose: it is always the one shown.
     */
    public function hasLineupChoice(): bool
    {
        return $this->lineups->count() > 1;
    }

    /**
     * @return Collection<int, TeamAssignedRouteCoverage>
     */
    public function getDungeonCoverage(): Collection
    {
        return $this->coverage->get($this->dungeon->id, collect());
    }

    public function getAnswer(): ?TeamAssignedRouteCoverage
    {
        return $this->getDungeonCoverage()
            ->first(fn(TeamAssignedRouteCoverage $coverage): bool => $coverage->levels->contains($this->keyLevel));
    }

    public function getAnswerDungeonRoute(): ?DungeonRoute
    {
        return $this->dungeonRoutes->firstWhere('id', $this->getAnswer()?->assignedRoute->dungeon_route_id);
    }

    /**
     * The season a route was made for when that started before the one shown, else null.
     */
    public function getEarlierSeason(DungeonRoute $dungeonRoute): ?Season
    {
        return $dungeonRoute->isFromBefore($this->season) ? $dungeonRoute->season : null;
    }

    /**
     * Whether there is an assigned route for the dungeon, on this level when one is given. One from an earlier season does
     * not settle anything, see hasOutdatedAssignedRoute().
     */
    public function hasAssignedRoute(Dungeon $dungeon, ?int $keyLevel = null): bool
    {
        return $this->hasCoverage($dungeon, $keyLevel, false);
    }

    /**
     * Whether an assigned route from an earlier season is all there is.
     */
    public function hasOutdatedAssignedRoute(Dungeon $dungeon, ?int $keyLevel = null): bool
    {
        return !$this->hasAssignedRoute($dungeon, $keyLevel) && $this->hasCoverage($dungeon, $keyLevel, true);
    }

    /**
     * @param KeyLevelRange|null $wantedLevels The levels a route is wanted for, null when that is just the level shown
     */
    public function getProposedLevels(DungeonRoute $dungeonRoute, ?KeyLevelRange $wantedLevels = null): KeyLevelRange
    {
        $proposedLevels = $this->proposedLevels->get($dungeonRoute->id);
        if ($wantedLevels !== null) {
            return $proposedLevels?->intersect($wantedLevels) ?? $wantedLevels;
        }

        return $proposedLevels ?? new KeyLevelRange($this->keyLevel, $this->keyLevel);
    }

    /**
     * Which key levels have an assigned route, for every dungeon of the season.
     *
     * @return Collection<int, KeyLevelCoverageRow>
     */
    public function getKeyLevelCoverageRows(): Collection
    {
        return $this->dungeons->map(fn(Dungeon $dungeon): KeyLevelCoverageRow => KeyLevelCoverageRow::fromCovered(
            $dungeon,
            $this->season->getKeyLevelRange(),
            $this->coverage->get($dungeon->id, collect())->map(fn(TeamAssignedRouteCoverage $coverage): KeyLevelCoverageSegment => new KeyLevelCoverageSegment(
                $coverage->levels,
                $coverage->assignedRoute->dungeonRoute,
                // Without a choice of lineups there is nothing the team's default is an exception to
                $this->hasLineupChoice() && $coverage->isTeamDefault(),
                $this->getEarlierSeason($coverage->assignedRoute->dungeonRoute),
            )),
            $this->dungeonRouteCounts->get($dungeon->id, 0),
            $this->getHiddenLevels($dungeon),
        ))->values();
    }

    /**
     * What the dialog that assigns a route for $dungeon has to know, see assignedroutechanges.ts.
     *
     * @return array<string, mixed>
     */
    public function getAssignedRouteContext(): array
    {
        return [
            'lineup'          => $this->lineup === null ? null : ['id' => $this->lineup->id, 'name' => $this->lineup->name],
            'hasLineupChoice' => $this->hasLineupChoice(),
            'assignedRoutes'  => $this->assignedRoutes->where('dungeon_id', $this->dungeon->id)->map(static fn(TeamAssignedRoute $assignedRoute): array => [
                'id'        => $assignedRoute->id,
                'lineupId'  => $assignedRoute->team_lineup_id,
                'levels'    => ['min' => $assignedRoute->level_min, 'max' => $assignedRoute->level_max],
                'publicKey' => $assignedRoute->dungeonRoute->public_key,
                // The title of an unpublished route is its author's business
                'title' => self::isOpenToTeam($assignedRoute->dungeonRoute) ? $assignedRoute->dungeonRoute->title : null,
            ])->values()->all(),
        ];
    }

    /**
     * What is shown, as the choice that leads here. Give a lineup, dungeon or level to get the choice next to it.
     *
     * A team that is starting sees no key levels. Without one here, the overview opens on the levels of the first route
     * that is assigned.
     */
    public function getChoice(?TeamLineup $lineup = null, ?Dungeon $dungeon = null, ?int $keyLevel = null): TeamOverviewChoice
    {
        $lineup ??= $this->lineup;

        return new TeamOverviewChoice(
            $this->hasLineupChoice() && $lineup !== null ? (string)$lineup->id : null,
            ($dungeon ?? $this->dungeon)->slug,
            $keyLevel ?? ($this->isStarting ? null : $this->keyLevel),
        );
    }

    /**
     * The levels that lack their assigned route only because it is not published. The team's default is not missed where the
     * lineup has a route of its own.
     *
     * @return Collection<int, KeyLevelRange>
     */
    private function getHiddenLevels(Dungeon $dungeon): Collection
    {
        [$defaults, $own] = $this->assignedRoutes
            ->where('dungeon_id', $dungeon->id)
            ->partition(static fn(TeamAssignedRoute $assignedRoute): bool => $assignedRoute->isTeamDefault());
        $isHidden = static fn(TeamAssignedRoute $assignedRoute): bool => !self::isOpenToTeam($assignedRoute->dungeonRoute);
        $getRange = static fn(TeamAssignedRoute $assignedRoute): KeyLevelRange => $assignedRoute->getKeyLevelRange();

        return $own->filter($isHidden)->map($getRange)->values()
            ->concat($own->reduce(
                static fn(Collection $levels, TeamAssignedRoute $assignedRoute): Collection => $levels
                    ->flatMap(static fn(KeyLevelRange $range): array => $range->subtract($assignedRoute->getKeyLevelRange())),
                $defaults->filter($isHidden)->map($getRange)->values(),
            ))
            ->sortBy(static fn(KeyLevelRange $range): int => $range->min)
            ->values();
    }

    private function hasCoverage(Dungeon $dungeon, ?int $keyLevel, bool $isOutdated): bool
    {
        return $this->coverage->get($dungeon->id, collect())
            ->contains(fn(TeamAssignedRouteCoverage $coverage): bool => ($keyLevel === null || $coverage->levels->contains($keyLevel)) &&
                ($this->getEarlierSeason($coverage->assignedRoute->dungeonRoute) !== null) === $isOutdated);
    }

    private static function isOpenToTeam(DungeonRoute $dungeonRoute): bool
    {
        return in_array($dungeonRoute->published_state_id, DungeonRoute::OPEN_TO_TEAM_PUBLISHED_STATE_IDS, true);
    }
}
