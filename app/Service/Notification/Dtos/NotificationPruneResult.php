<?php

namespace App\Service\Notification\Dtos;

/**
 * How many rows one prune of the notification tables deleted, per reason.
 */
readonly class NotificationPruneResult
{
    public function __construct(
        public int $expiredMessages,
        public int $orphanedDeliveries,
        public int $orphanedGlobalReads,
        public int $readDeliveries,
        public int $unreadDeliveries,
    ) {
    }

    public function total(): int
    {
        return $this->expiredMessages
            + $this->orphanedDeliveries
            + $this->orphanedGlobalReads
            + $this->readDeliveries
            + $this->unreadDeliveries;
    }
}
