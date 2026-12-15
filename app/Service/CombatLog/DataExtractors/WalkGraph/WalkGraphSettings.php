<?php

namespace App\Service\CombatLog\DataExtractors\WalkGraph;

/**
 * The keystoneguru.walk_graph settings the walk edges are measured with.
 */
final readonly class WalkGraphSettings
{
    public function __construct(
        public float $cellSize,
        public float $maxStepSeconds,
        public float $maxStepDistance,
        public float $maxSpeed,
    ) {
    }

    public static function fromConfig(): self
    {
        return new self(
            (float)config('keystoneguru.walk_graph.cell_size'),
            (float)config('keystoneguru.walk_graph.max_step_seconds'),
            (float)config('keystoneguru.walk_graph.max_step_distance'),
            (float)config('keystoneguru.walk_graph.max_speed'),
        );
    }
}
