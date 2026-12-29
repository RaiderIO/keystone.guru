<?php

namespace App\Service\DungeonRoute\Dtos;

use App\Logic\Structs\KeyLevelRange;
use App\Models\Dungeon;
use Illuminate\Support\Collection;

/**
 * Which key levels of one dungeon have a route, for common/dungeonroute/coverage/keylevel.blade.php.
 */
readonly class KeyLevelCoverageRow
{
    /**
     * @param Collection<int, KeyLevelCoverageSegment> $segments          Every key level once, lowest first
     * @param int                                      $dungeonRouteCount Of all routes for the dungeon, on a segment or not
     * @param Collection<int, KeyLevelRange>           $hiddenLevels      Of routes that were chosen but that nobody can open right now
     */
    private function __construct(
        public Dungeon    $dungeon,
        public Collection $segments,
        public int        $dungeonRouteCount,
        public Collection $hiddenLevels,
    ) {
    }

    /**
     * Whether any key level has a route for the season shown.
     */
    public function hasRoute(): bool
    {
        return $this->segments->contains(static fn(KeyLevelCoverageSegment $segment): bool => $segment->dungeonRoute !== null && $segment->earlierSeason === null);
    }

    public function hasOutdatedRoute(): bool
    {
        return $this->segments->contains(static fn(KeyLevelCoverageSegment $segment): bool => $segment->earlierSeason !== null);
    }

    /**
     * Cuts everything to $levels, and adds a segment for every range of them that no route covers.
     *
     * @param Collection<int, KeyLevelCoverageSegment> $covered      Must not overlap
     * @param Collection<int, KeyLevelRange>           $hiddenLevels
     */
    public static function fromCovered(
        Dungeon       $dungeon,
        KeyLevelRange $levels,
        Collection    $covered,
        int           $dungeonRouteCount,
        Collection    $hiddenLevels,
    ): self {
        $covered = $covered
            ->map(static fn(KeyLevelCoverageSegment $segment): ?KeyLevelCoverageSegment => $segment->intersect($levels))
            ->filter()
            ->values();
        $hiddenLevels = $hiddenLevels
            ->map(static fn(KeyLevelRange $hidden): ?KeyLevelRange => $hidden->intersect($levels))
            ->filter()
            ->values();

        $gaps = [$levels];
        foreach ($covered as $segment) {
            $gaps = array_merge(...array_map(
                static fn(KeyLevelRange $gap): array => $gap->subtract($segment->levels),
                $gaps,
            ));
        }

        return new self(
            $dungeon,
            $covered
                ->concat(array_map(static fn(KeyLevelRange $gap): KeyLevelCoverageSegment => new KeyLevelCoverageSegment($gap), $gaps))
                ->sortBy(static fn(KeyLevelCoverageSegment $segment): int => $segment->levels->min)
                ->values(),
            $dungeonRouteCount,
            $hiddenLevels,
        );
    }
}
