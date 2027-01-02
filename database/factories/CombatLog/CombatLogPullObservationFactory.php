<?php

namespace Database\Factories\CombatLog;

use App\Models\CombatLog\CombatLogPullObservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CombatLogPullObservation>
 */
class CombatLogPullObservationFactory extends Factory
{
    protected $model = CombatLogPullObservation::class;

    public function definition(): array
    {
        $runId = $this->faker->unique()->numberBetween(900_000_000, 999_999_999);

        return [
            'dungeon_id'      => $this->faker->numberBetween(900_000, 999_999),
            'run_key'         => sprintf('run:%d', $runId),
            'combat_log_path' => sprintf('/tmp/run_%d_segment_1.txt', $runId),
            'run_index'       => 0,
            'pull_index'      => 0,
            'key_level'       => $this->faker->numberBetween(2, 20),
            'affix_group_id'  => null,
            'season_id'       => null,
            'run_at'          => null,
            'encounter_id'    => null,
            'duration_ms'     => $this->faker->numberBetween(10_000, 90_000),
            'npcs'            => [],
            'killed_max_hp'   => $this->faker->numberBetween(1_000_000, 100_000_000),
            'player_deaths'   => 0,
            'party_spec_ids'  => [],
        ];
    }
}
