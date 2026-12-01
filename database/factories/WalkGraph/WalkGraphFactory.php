<?php

namespace Database\Factories\WalkGraph;

use App\Logic\WalkGraph\WalkGrid;
use App\Models\WalkGraph\WalkGraph;
use App\Models\WalkGraph\WalkGraphSource;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @extends Factory<WalkGraph>
 */
class WalkGraphFactory extends Factory
{
    protected $model = WalkGraph::class;

    public function definition(): array
    {
        return [
            'ui_map_id'                    => $this->faker->unique()->numberBetween(900_000, 999_999),
            'source'                       => WalkGraphSource::CombatLog,
            'cell_size'                    => 3.0,
            'run_count'                    => 1,
            'node_count'                   => 2,
            'edge_count'                   => 1,
            'largest_component_node_count' => 2,
            'edges'                        => WalkGrid::encodeEdgeCounts([(WalkGrid::edgeKey(0, 0, 1, 0) ?? throw new LogicException('Neighbouring cells always share an edge')) => 1]),
            'built_at'                     => Carbon::now(),
        ];
    }

    public function seeded(): static
    {
        return $this->state(fn() => ['source' => WalkGraphSource::Seeder]);
    }
}
