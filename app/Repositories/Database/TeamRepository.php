<?php

namespace App\Repositories\Database;

use App\Models\PublishedState;
use App\Models\Team;
use App\Models\TeamUser;
use App\Models\User;
use App\Repositories\Interfaces\TeamRepositoryInterface;
use App\Service\Team\Dtos\TeamSummary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class TeamRepository extends DatabaseRepository implements TeamRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(Team::class);
    }

    public function lockForUpdate(Team $team): void
    {
        Team::query()->without('iconFile')->whereKey($team->id)->lockForUpdate()->first();
    }

    public function getSummariesOfUser(User $user): Collection
    {
        return $this->summaryQuery($user)
            ->whereHas('teamUsers', static fn(Builder $builder): Builder => $builder->where('user_id', $user->id))
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->toBase()
            ->map(static fn(Team $team): TeamSummary => TeamSummary::fromTeam($team));
    }

    public function getSummary(Team $team, ?User $user): TeamSummary
    {
        return TeamSummary::fromTeam($this->summaryQuery($user)->findOrFail($team->id));
    }

    public function countAll(): int
    {
        return Team::count();
    }

    /**
     * @return Builder<Team>
     */
    private function summaryQuery(?User $user): Builder
    {
        $visibleToTheTeam = static fn(Builder $builder): Builder => $builder->whereIn('published_state_id', [
            PublishedState::ALL[PublishedState::TEAM],
            PublishedState::ALL[PublishedState::WORLD],
            PublishedState::ALL[PublishedState::WORLD_WITH_LINK],
        ]);

        return Team::query()
            ->select('teams.*')
            ->selectSub(
                TeamUser::query()
                    ->without('user')
                    ->select('role')
                    ->whereColumn('team_id', 'teams.id')
                    ->where('user_id', $user?->id)
                    ->limit(1),
                'summary_role',
            )
            ->withCount([
                'teamUsers as summary_member_count',
                'dungeonRoutes as summary_route_count' => $visibleToTheTeam,
            ])
            ->withMax(['dungeonRoutes as summary_newest_route_created_at' => $visibleToTheTeam], 'created_at');
    }
}
