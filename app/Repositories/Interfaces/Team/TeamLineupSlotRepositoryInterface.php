<?php

namespace App\Repositories\Interfaces\Team;

use App\Models\Team\TeamLineupSlot;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method TeamLineupSlot                  create(array<string, mixed> $attributes)
 * @method TeamLineupSlot|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method TeamLineupSlot                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method TeamLineupSlot                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                            save(TeamLineupSlot $model)
 * @method bool                            update(TeamLineupSlot $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                            delete(TeamLineupSlot $model)
 * @method Collection<int, TeamLineupSlot> all()
 * @method bool                            exists(array<string, mixed> $columns)
 */
interface TeamLineupSlotRepositoryInterface extends BaseRepositoryInterface
{
}
