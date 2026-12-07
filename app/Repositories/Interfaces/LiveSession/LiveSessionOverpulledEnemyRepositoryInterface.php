<?php

namespace App\Repositories\Interfaces\LiveSession;

use App\Models\Enemy;
use App\Models\LiveSession\LiveSession;
use App\Models\LiveSession\LiveSessionOverpulledEnemy;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method LiveSessionOverpulledEnemy                  create(array<string, mixed> $attributes)
 * @method LiveSessionOverpulledEnemy|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method LiveSessionOverpulledEnemy                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method LiveSessionOverpulledEnemy                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                                        save(LiveSessionOverpulledEnemy $model)
 * @method bool                                        update(LiveSessionOverpulledEnemy $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                                        delete(LiveSessionOverpulledEnemy $model)
 * @method Collection<int, LiveSessionOverpulledEnemy> all()
 * @method bool                                        exists(array<int, string> $columns)
 */
interface LiveSessionOverpulledEnemyRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * The session's overpulled enemy row for the enemy's npc/mdt pair.
     */
    public function findByEnemy(LiveSession $liveSession, Enemy $enemy): ?LiveSessionOverpulledEnemy;

    /**
     * The session's overpulled enemy row for the enemy's npc/mdt pair in the given kill zone, or an unsaved one carrying
     * those values. A row for the same pair in another kill zone is not matched.
     */
    public function firstOrNewByEnemy(LiveSession $liveSession, Enemy $enemy, int $killZoneId): LiveSessionOverpulledEnemy;

    /**
     * Records the enemy's npc/mdt pair as overpulled into the given kill zone. A pair that is already recorded keeps
     * the kill zone it was first attributed to.
     */
    public function firstOrCreateByEnemy(LiveSession $liveSession, Enemy $enemy, int $killZoneId): LiveSessionOverpulledEnemy;
}
