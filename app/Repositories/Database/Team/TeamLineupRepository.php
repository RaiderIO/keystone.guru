<?php

namespace App\Repositories\Database\Team;

use App\Models\Team\TeamLineup;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Team\TeamLineupRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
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
        return $this->getByTeamIdQuery($teamId)->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getByTeamIdWithAssignedRouteCounts(int $teamId): Collection
    {
        return $this->getByTeamIdQuery($teamId)->withCount('assignedRoutes')->get();
    }

    public function getMaxPosition(int $teamId): int
    {
        return (int)TeamLineup::query()->where('team_id', $teamId)->max('position');
    }

    public function updatePosition(int $teamLineupId, int $position): void
    {
        TeamLineup::query()->whereKey($teamLineupId)->update(['position' => $position]);
    }

    public function findByTeamIdForUpdate(int $teamId, int $teamLineupId): ?TeamLineup
    {
        return TeamLineup::query()
            ->where('team_id', $teamId)
            ->whereKey($teamLineupId)
            ->lockForUpdate()
            ->first();
    }

    /**
     * @return Builder<TeamLineup>
     */
    private function getByTeamIdQuery(int $teamId): Builder
    {
        return TeamLineup::query()
            ->with([
                'slots.characterClass',
                'slots.characterClassSpecialization.class',
                'slots.user',
            ])
            ->where('team_id', $teamId)
            ->orderBy('position')
            ->orderBy('id');
    }
}
