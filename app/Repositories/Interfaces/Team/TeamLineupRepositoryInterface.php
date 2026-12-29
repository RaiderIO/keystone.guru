<?php

namespace App\Repositories\Interfaces\Team;

use App\Models\Team\TeamLineup;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method TeamLineup                  create(array<string, mixed> $attributes)
 * @method TeamLineup|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method TeamLineup                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method TeamLineup                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                        save(TeamLineup $model)
 * @method bool                        update(TeamLineup $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                        delete(TeamLineup $model)
 * @method Collection<int, TeamLineup> all()
 * @method bool                        exists(array<string, mixed> $columns)
 */
interface TeamLineupRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * @return Collection<int, TeamLineup> Oldest first, with their slots and what a slot shows loaded
     */
    public function getByTeamId(int $teamId): Collection;

    /**
     * Must be called in a transaction, which holds the lineup until it ends.
     */
    public function findByTeamIdForUpdate(int $teamId, int $teamLineupId): ?TeamLineup;
}
