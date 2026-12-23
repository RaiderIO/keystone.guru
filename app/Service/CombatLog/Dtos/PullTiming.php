<?php

namespace App\Service\CombatLog\Dtos;

use Illuminate\Support\Carbon;

/**
 * When a pull of a real run was fought: from the first engage to the last death of its enemies.
 */
readonly class PullTiming
{
    public function __construct(
        public Carbon $firstEngagedAt,
        public Carbon $lastDiedAt,
    ) {
    }

    /**
     * This timing, widened to an enemy that was fought in the same pull.
     */
    public function including(Carbon $engagedAt, Carbon $diedAt): self
    {
        return new self(
            $engagedAt->isBefore($this->firstEngagedAt) ? $engagedAt : $this->firstEngagedAt,
            $diedAt->isAfter($this->lastDiedAt) ? $diedAt : $this->lastDiedAt,
        );
    }

    /**
     * @return float The seconds from the previous pull's last death to this pull's first engage, negative when they overlap.
     */
    public function getSecondsAfter(self $previousPullTiming): float
    {
        return ($this->firstEngagedAt->getTimestampMs() - $previousPullTiming->lastDiedAt->getTimestampMs()) / 1000;
    }

    public function isChainedInto(self $previousPullTiming): bool
    {
        return $this->getSecondsAfter($previousPullTiming) < 0;
    }
}
