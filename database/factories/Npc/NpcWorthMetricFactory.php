<?php

namespace Database\Factories\Npc;

use App\Models\Npc\NpcWorthMetric;
use App\Models\Season;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NpcWorthMetric>
 */
class NpcWorthMetricFactory extends Factory
{
    protected $model = NpcWorthMetric::class;

    public function definition(): array
    {
        return [
            'season_id'           => Season::SEASON_MIDNIGHT_S1,
            'dungeon_id'          => $this->faker->numberBetween(900_000, 999_999),
            'npc_id'              => $this->faker->numberBetween(900_000_000, 999_999_999),
            'key_level_min'       => 2,
            'key_level_max'       => 9,
            'run_count'           => 10,
            'runs_seen'           => 10,
            'runs_killed'         => 8,
            'units_seen'          => 30,
            'units_summoned'      => 0,
            'units_engaged'       => 26,
            'units_killed'        => 24,
            'killed_max_hp'       => 240_000_000,
            'killed_damage_taken' => 240_000_000,
            'engaged_ms'          => 600_000,
            'damage_done'         => 30_000_000,
            'player_deaths'       => 0,
            'casts_started'       => 40,
            'casts_interrupted'   => 20,
            'casts_completed'     => 20,
            'debuffs_applied'     => 0,
            'dispelled'           => 0,
            'purged'              => 0,
            'healing'             => 0,
            'boss_attempts'       => null,
            'boss_kills'          => null,
        ];
    }
}
