<?php

namespace Database\Factories\LiveSession;

use App\Models\LiveSession\LiveSession;
use App\Models\LiveSession\LiveSessionOverpulledEnemy;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LiveSessionOverpulledEnemy>
 */
class LiveSessionOverpulledEnemyFactory extends Factory
{
    protected $model = LiveSessionOverpulledEnemy::class;

    public function definition(): array
    {
        return [
            'live_session_id' => LiveSession::factory(),
            'kill_zone_id'    => $this->faker->numberBetween(1, 100000),
            'npc_id'          => $this->faker->numberBetween(10000, 100000),
            'mdt_id'          => $this->faker->numberBetween(1, 100),
        ];
    }
}
