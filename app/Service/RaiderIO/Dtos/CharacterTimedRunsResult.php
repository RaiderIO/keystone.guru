<?php

namespace App\Service\RaiderIO\Dtos;

use App\Service\RaiderIO\Enums\CharacterTimedRunsFailure;
use Illuminate\Support\Collection;

/**
 * The outcome of asking Raider.IO for a character in one season: either its class, timed runs and score, or why there are
 * none.
 */
readonly class CharacterTimedRunsResult
{
    /**
     * @param Collection<int, CharacterTimedRun> $runs
     */
    private function __construct(
        public ?string                    $classSlug,
        public Collection                 $runs,
        public ?CharacterScore            $score,
        public ?CharacterTimedRunsFailure $failure,
    ) {
    }

    /**
     * @param string                             $classSlug As CharacterClass::$slug
     * @param Collection<int, CharacterTimedRun> $runs      In no order, and possibly several of the same dungeon
     * @param CharacterScore|null                $score     Null when the character has none in the season
     */
    public static function answered(string $classSlug, Collection $runs, ?CharacterScore $score = null): self
    {
        return new self($classSlug, $runs, $score, null);
    }

    public static function failed(CharacterTimedRunsFailure $failure): self
    {
        return new self(null, collect(), null, $failure);
    }
}
