<?php

namespace App\Service\RaiderIO\Dtos;

use App\Service\RaiderIO\Enums\CombatLogSegmentsUnavailableReason;

/**
 * The outcome of asking Raider.IO for a run's combat log segments: either the segments, or the reason
 * there are none.
 */
readonly class CombatLogSegmentsResult
{
    private function __construct(
        public ?CombatLogSegmentsResponse          $response,
        public ?CombatLogSegmentsUnavailableReason $unavailableReason,
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->response !== null;
    }

    /**
     * @return CombatLogSegment[]
     */
    public function getSegments(): array
    {
        return $this->response->segments ?? [];
    }

    public static function available(CombatLogSegmentsResponse $response): self
    {
        return new self($response, null);
    }

    public static function unavailable(CombatLogSegmentsUnavailableReason $reason): self
    {
        return new self(null, $reason);
    }
}
