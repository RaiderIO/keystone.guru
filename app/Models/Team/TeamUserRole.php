<?php

namespace App\Models\Team;

/**
 * The role a user holds within a team (team_users.role, teams.default_role). Not to be confused with the Laratrust
 * site roles in App\Models\Laratrust\Role, some of which share a name.
 */
enum TeamUserRole: string
{
    case Member       = 'member';
    case Collaborator = 'collaborator';
    case Moderator    = 'moderator';
    case Admin        = 'admin';

    /**
     * Higher outranks lower. Stored as-is in dungeon_route_changes.team_role.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Member       => 1,
            self::Collaborator => 2,
            self::Moderator    => 3,
            self::Admin        => 4,
        };
    }

    public function isAtLeast(self $role): bool
    {
        return $this->rank() >= $role->rank();
    }

    public function outranks(self $role): bool
    {
        return $this->rank() > $role->rank();
    }

    /**
     * @return list<self> Every role, highest rank first.
     */
    public static function casesByRankDescending(): array
    {
        $cases = self::cases();
        usort($cases, static fn(self $a, self $b): int => $b->rank() <=> $a->rank());

        return $cases;
    }
}
