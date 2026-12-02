<?php

namespace App\Repositories\Interfaces\Notification;

use App\Models\Notification\NotificationScanState;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method NotificationScanState                  create(array<string, mixed> $attributes)
 * @method NotificationScanState|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method NotificationScanState                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method NotificationScanState                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                                   save(NotificationScanState $model)
 * @method bool                                   update(NotificationScanState $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                                   delete(NotificationScanState $model)
 * @method Collection<int, NotificationScanState> all()
 * @method bool                                   exists(array<int, string> $columns)
 */
interface NotificationScanStateRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * The state of the given scan, created without a watermark when the scan never ran before.
     */
    public function findOrCreateByKey(string $key): NotificationScanState;
}
