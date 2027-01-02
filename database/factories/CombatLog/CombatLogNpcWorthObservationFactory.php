<?php

namespace Database\Factories\CombatLog;

use App\Models\CombatLog\CombatLogNpcWorthObservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CombatLogNpcWorthObservation>
 */
class CombatLogNpcWorthObservationFactory extends Factory
{
    protected $model = CombatLogNpcWorthObservation::class;

    public function definition(): array
    {
        $runId = $this->faker->unique()->numberBetween(900_000_000, 999_999_999);
        $maxHp = $this->faker->numberBetween(1_000_000, 20_000_000);

        return [
            'dungeon_id'          => $this->faker->numberBetween(900_000, 999_999),
            'npc_id'              => $this->faker->numberBetween(900_000, 999_999),
            'run_key'             => sprintf('run:%d', $runId),
            'combat_log_path'     => sprintf('/tmp/run_%d_segment_1.txt', $runId),
            'run_index'           => 0,
            'key_level'           => $this->faker->numberBetween(2, 20),
            'affix_group_id'      => null,
            'season_id'           => null,
            'run_at'              => null,
            'units_seen'          => 1,
            'units_summoned'      => 0,
            'units_engaged'       => 1,
            'units_killed'        => 1,
            'max_hp'              => $maxHp,
            'killed_max_hp'       => $maxHp,
            'engaged_ms'          => $this->faker->numberBetween(5_000, 60_000),
            'damage_taken'        => $maxHp,
            'killed_damage_taken' => $maxHp,
            'damage_done'         => $this->faker->numberBetween(0, 5_000_000),
            'player_deaths'       => 0,
            'spells'              => [],
        ];
    }
}
