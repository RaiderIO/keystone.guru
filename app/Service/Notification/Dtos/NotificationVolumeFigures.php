<?php

namespace App\Service\Notification\Dtos;

/**
 * The notification volume of one day and type, or a sum of several of them - then without a type, and without a
 * date when it spans more than one day. The type is the stored value of a
 * {@see \App\Models\Notification\Enums\NotificationType}, kept as a string so a retired type still reports.
 */
readonly class NotificationVolumeFigures
{
    public function __construct(
        public ?string $date,
        public ?string $type,
        public int     $targetedMessages,
        public int     $targetedDeliveries,
        public int     $globalMessages,
        public int     $globalAudience,
        public int     $reads,
    ) {
    }

    /**
     * The mail this volume would have cost had every recipient opted into email for every type.
     */
    public function emailUpperBound(): int
    {
        return $this->targetedDeliveries + $this->globalAudience;
    }

    /**
     * @param array<int, self> $figures
     */
    public static function sum(?string $date, array $figures): self
    {
        return new self(
            $date,
            null,
            array_sum(array_map(static fn(self $f): int => $f->targetedMessages, $figures)),
            array_sum(array_map(static fn(self $f): int => $f->targetedDeliveries, $figures)),
            array_sum(array_map(static fn(self $f): int => $f->globalMessages, $figures)),
            array_sum(array_map(static fn(self $f): int => $f->globalAudience, $figures)),
            array_sum(array_map(static fn(self $f): int => $f->reads, $figures)),
        );
    }
}
