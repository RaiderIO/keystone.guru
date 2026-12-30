<?php

namespace App\Repositories\Interfaces;

use App\Models\Team;
use App\Models\User;
use App\Repositories\BaseRepositoryInterface;
use App\Service\Team\Dtos\TeamSummary;
use Illuminate\Support\Collection;

/**
 * @method Team                  create(array<string, mixed> $attributes)
 * @method Team|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method Team                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method Team                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                  save(Team $model)
 * @method bool                  update(Team $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                  delete(Team $model)
 * @method Collection<int, Team> all()
 * @method bool                  exists(array<int, string> $columns)
 */
interface TeamRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Takes a row lock on the team until the surrounding transaction ends, serialising concurrent changes to its members.
     */
    public function lockForUpdate(Team $team): void;

    /**
     * Every team the user is in, by name.
     *
     * @return Collection<int, TeamSummary>
     */
    public function getSummariesOfUser(User $user): Collection;

    /**
     * @param User|null $user Whose role in the team the summary tells
     */
    public function getSummary(Team $team, ?User $user): TeamSummary;

    public function countAll(): int;
}
