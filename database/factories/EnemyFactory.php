<?php

namespace Database\Factories;

use App\Models\Enemy;
use App\Models\Mapping\MapObjectFaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Enemy> */
class EnemyFactory extends Factory
{
    protected $model = Enemy::class;

    public function definition(): array
    {
        return [
            'mdt_id'                        => $this->faker->randomNumber(),
            'mdt_npc_id'                    => null,
            'mdt_scale'                     => 1,
            'mdt_x'                         => (string)$this->faker->randomFloat(0, 100),
            'mdt_y'                         => (string)$this->faker->randomFloat(0, 100),
            'seasonal_type'                 => null,
            'seasonal_index'                => $this->faker->randomNumber(),
            'teeming'                       => null,
            'faction'                       => MapObjectFaction::Any,
            'required'                      => $this->faker->boolean(),
            'skippable'                     => $this->faker->boolean(),
            'hyper_respawn'                 => $this->faker->boolean(),
            'kill_priority'                 => $this->faker->randomNumber(),
            'enemy_forces_override'         => $this->faker->randomNumber(),
            'enemy_forces_override_teeming' => $this->faker->randomNumber(),
            'dungeon_difficulty'            => $this->faker->randomNumber(),
            'lat'                           => $this->faker->latitude(),
            'lng'                           => $this->faker->longitude(),

            // Negative on purpose: this app has no foreign keys, and mapping_version_id is a signed
            // int, so a negative value can never collide with a real (positive, auto-increment)
            // MappingVersion id - even if a factory-created row leaks into the shared dev DB.
            'mapping_version_id' => -$this->faker->randomNumber(),
            'enemy_pack_id'      => null,
            'enemy_patrol_id'    => null,
            'npc_id'             => $this->faker->numberBetween(1000000, 9999999),
            'floor_id'           => $this->faker->randomNumber(),
            'exclusive_enemy_id' => null,
        ];
    }
}
