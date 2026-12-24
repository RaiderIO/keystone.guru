<?php

namespace App\Service\EnemyForces\Dtos;

/** The outcome of diffing one game build's enemy forces against ours. */
class EnemyForcesDb2Report
{
    /** @param array<int, DungeonEnemyForcesDiff> $dungeonDiffs keyed by dungeon id */
    public function __construct(
        public readonly string $product,
        public readonly string $build,
        public readonly array  $dungeonDiffs,
    ) {
    }
}
