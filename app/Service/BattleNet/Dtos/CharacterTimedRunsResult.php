<?php

namespace App\Service\BattleNet\Dtos;

use Illuminate\Support\Collection;

readonly class CharacterTimedRunsResult
{
    /**
     * @param Collection<int, CharacterTimedRun> $runs              The best timed run per dungeon, empty on a failure
     * @param int|null                           $retryAfterSeconds How long Blizzard asks to wait, when rate limited
     */
    public function __construct(
        public Collection            $runs,
        public ?CharacterRunsFailure $failure = null,
        public ?int                  $retryAfterSeconds = null,
    ) {
    }

    public static function failed(CharacterRunsFailure $failure, ?int $retryAfterSeconds = null): self
    {
        return new self(collect(), $failure, $retryAfterSeconds);
    }
}
