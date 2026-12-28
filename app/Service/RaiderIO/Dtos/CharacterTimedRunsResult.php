<?php

namespace App\Service\RaiderIO\Dtos;

use App\Service\RaiderIO\Enums\CharacterTimedRunsFailure;
use Illuminate\Support\Collection;

/**
 * The outcome of asking Raider.IO for a character in one season: either its class, its timed runs and its scores, or
 * why there are none.
 */
readonly class CharacterTimedRunsResult
{
    /**
     * @param Collection<int, CharacterTimedRun> $runs
     * @param Collection<int, CharacterScore>    $scores
     * @param string|null                        $mismatch Where the answer is not what we know, when that is the failure
     */
    private function __construct(
        public ?string                    $classSlug,
        public Collection                 $runs,
        public Collection                 $scores,
        public ?CharacterTimedRunsFailure $failure,
        public ?string                    $mismatch = null,
    ) {
    }

    /**
     * @param string                             $classSlug As CharacterClass::$slug
     * @param Collection<int, CharacterTimedRun> $runs      In no order, and possibly several of the same dungeon
     * @param Collection<int, CharacterScore>    $scores    By season id, of the seasons asked for in which it has one
     */
    public static function answered(string $classSlug, Collection $runs, Collection $scores = new Collection()): self
    {
        return new self($classSlug, $runs, $scores, null);
    }

    public static function failed(CharacterTimedRunsFailure $failure, ?string $mismatch = null): self
    {
        return new self(null, collect(), collect(), $failure, $mismatch);
    }
}
