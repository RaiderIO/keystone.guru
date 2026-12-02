<?php

namespace App\Repositories\Database\Notification;

use App\Models\Notification\NotificationScanState;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Notification\NotificationScanStateRepositoryInterface;

class NotificationScanStateRepository extends DatabaseRepository implements NotificationScanStateRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(NotificationScanState::class);
    }

    /**
     * {@inheritDoc}
     */
    public function findOrCreateByKey(string $key): NotificationScanState
    {
        return NotificationScanState::query()->firstOrCreate(['key' => $key]);
    }
}
