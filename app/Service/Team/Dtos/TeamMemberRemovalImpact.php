<?php

namespace App\Service\Team\Dtos;

/**
 * What a team loses, and who takes it over, when one of its members leaves or is removed.
 */
readonly class TeamMemberRemovalImpact
{
    /**
     * @param int         $routeCount   Every route the member has on the team, those the others cannot see included.
     * @param string|null $newAdminName Null when nobody is promoted.
     * @param bool        $disbandsTeam The member is the last one left.
     */
    public function __construct(
        public int     $routeCount,
        public ?string $newAdminName,
        public bool    $disbandsTeam,
    ) {
    }
}
