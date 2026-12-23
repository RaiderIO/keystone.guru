<?php

namespace App\Service\Team\Dtos;

use App\Logic\Structs\KeyLevelRange;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Season;
use App\Models\Team\TeamAgreedRoute;
use App\Models\Team\TeamLineup;
use App\Service\Team\Enums\TeamOverviewNotice;
use Illuminate\Support\Collection;

/**
 * Which route a team runs in one dungeon at one key level, with everything there is to choose from.
 */
readonly class TeamOverview
{
    /**
     * @param int                                                       $teamDungeonRouteCount Of every dungeon, in or out of the season
     * @param Collection<int, TeamLineup>                               $lineups
     * @param TeamLineup|null                                           $lineup                Null when the team has no lineups
     * @param Collection<int, Dungeon>                                  $dungeons              Of the season
     * @param Collection<int, Collection<int, TeamAgreedRouteCoverage>> $coverage              By dungeon id, for $lineup
     * @param Collection<int, DungeonRoute>                             $dungeonRoutes         Every route of the team for $dungeon, the agreed ones first
     * @param Collection<int, KeyLevelRange>                            $proposedLevels        By route id: the levels to agree on each of $dungeonRoutes for, unless a moderator changes them
     * @param Collection<int, TeamAgreedRoute>                          $agreedRoutes          What agreeing on a route for $dungeon can change, unpublished routes included
     * @param array<int, TeamOverviewNotice>                            $notices
     */
    public function __construct(
        public Season      $season,
        public int         $teamDungeonRouteCount,
        public Collection  $lineups,
        public ?TeamLineup $lineup,
        public Collection  $dungeons,
        public Dungeon     $dungeon,
        public int         $keyLevel,
        public Collection  $coverage,
        public Collection  $dungeonRoutes,
        public Collection  $proposedLevels,
        public Collection  $agreedRoutes,
        public array       $notices,
    ) {
    }

    /**
     * With a single lineup there is nothing to choose: it is always the one shown.
     */
    public function hasLineupChoice(): bool
    {
        return $this->lineups->count() > 1;
    }

    /**
     * @return Collection<int, TeamAgreedRouteCoverage>
     */
    public function getDungeonCoverage(): Collection
    {
        return $this->coverage->get($this->dungeon->id, collect());
    }

    public function getAnswer(): ?TeamAgreedRouteCoverage
    {
        return $this->getDungeonCoverage()
            ->first(fn(TeamAgreedRouteCoverage $coverage): bool => $coverage->levels->contains($this->keyLevel));
    }

    public function getAnswerDungeonRoute(): ?DungeonRoute
    {
        return $this->dungeonRoutes->firstWhere('id', $this->getAnswer()?->agreedRoute->dungeon_route_id);
    }

    public function getProposedLevels(DungeonRoute $dungeonRoute): KeyLevelRange
    {
        return $this->proposedLevels->get($dungeonRoute->id) ?? new KeyLevelRange($this->keyLevel, $this->keyLevel);
    }

    /**
     * What is shown, as the choice that leads here. Give a lineup, dungeon or level to get the choice next to it.
     */
    public function getChoice(?TeamLineup $lineup = null, ?Dungeon $dungeon = null, ?int $keyLevel = null): TeamOverviewChoice
    {
        $lineup ??= $this->lineup;

        return new TeamOverviewChoice(
            $this->hasLineupChoice() && $lineup !== null ? (string)$lineup->id : null,
            ($dungeon ?? $this->dungeon)->slug,
            $keyLevel ?? $this->keyLevel,
        );
    }
}
