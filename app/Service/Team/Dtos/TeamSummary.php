<?php

namespace App\Service\Team\Dtos;

use App\Models\Team;
use App\Models\Team\TeamUserRole;
use Illuminate\Support\Carbon;

/**
 * What a team is at a glance, without anything about who is in it or which routes it has.
 */
readonly class TeamSummary
{
    public function __construct(
        public Team          $team,
        /** Null for whoever is not in the team */
        public ?TeamUserRole $role,
        public int           $memberCount,
        /** Only the routes the whole team may open */
        public int           $routeCount,
        /** When the newest of those routes was made. When it joined the team is not recorded */
        public ?Carbon       $newestRouteCreatedAt,
    ) {
    }

    /**
     * @param Team $team With the summary_* columns of TeamRepository
     */
    public static function fromTeam(Team $team): self
    {
        $role                 = $team->getAttribute('summary_role');
        $newestRouteCreatedAt = $team->getAttribute('summary_newest_route_created_at');

        return new self(
            $team,
            $role === null ? null : TeamUserRole::from($role),
            (int)$team->getAttribute('summary_member_count'),
            (int)$team->getAttribute('summary_route_count'),
            $newestRouteCreatedAt === null ? null : Carbon::parse($newestRouteCreatedAt),
        );
    }
}
