<?php

namespace App\Repositories\Database;

use App\Models\TeamUser;
use App\Repositories\Interfaces\TeamUserRepositoryInterface;

class TeamUserRepository extends DatabaseRepository implements TeamUserRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(TeamUser::class);
    }

    /**
     * {@inheritDoc}
     */
    public function getUserIdsByTeamId(int $teamId): array
    {
        return TeamUser::query()
            ->where('team_id', $teamId)
            ->pluck('user_id')
            ->map(static fn($userId): int => (int)$userId)
            ->all();
    }

    public function getTeamIdsByUserId(int $userId): array
    {
        return array_values(TeamUser::query()
            ->where('user_id', $userId)
            ->pluck('team_id')
            ->map(static fn($teamId): int => (int)$teamId)
            ->all());
    }

    public function lockByTeamId(int $teamId): void
    {
        TeamUser::query()->where('team_id', $teamId)->lockForUpdate()->pluck('id');
    }
}
