<?php

namespace App\Repositories\Database\Team;

use App\Models\Team\TeamLineup;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Team\TeamLineupRepositoryInterface;
use Illuminate\Support\Collection;

class TeamLineupRepository extends DatabaseRepository implements TeamLineupRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(TeamLineup::class);
    }

    /**
     * {@inheritDoc}
     */
    public function getByTeamId(int $teamId): Collection
    {
        return TeamLineup::query()
            ->with([
                'slots.characterClass',
                'slots.characterClassSpecialization.class',
                'slots.user',
            ])
            ->where('team_id', $teamId)
            ->orderBy('id')
            ->get();
    }

    public function findByTeamIdForUpdate(int $teamId, int $teamLineupId): ?TeamLineup
    {
        return TeamLineup::query()
            ->where('team_id', $teamId)
            ->whereKey($teamLineupId)
            ->lockForUpdate()
            ->first();
    }
}
