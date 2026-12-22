<?php

namespace Database\Factories;

use App\Models\GameServerRegion;
use App\Models\User;
use App\Models\UserBattleNetAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserBattleNetAccount>
 */
class UserBattleNetAccountFactory extends Factory
{
    protected $model = UserBattleNetAccount::class;

    /**
     * Define the model's default state: a fresh user who linked through Europe.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id'               => User::factory(),
            'battle_net_account_id' => $this->faker->unique()->numberBetween(2 ** 32, 2 ** 48), // above 32 bits on purpose
            'battletag'             => sprintf('%s#%d', $this->faker->firstName(), $this->faker->numberBetween(1000, 99999)),
            'game_server_region_id' => GameServerRegion::ALL[GameServerRegion::EUROPE],
            'scope'                 => 'wow.profile',
            'linked_at'             => now(),
            'characters_synced_at'  => now(),
        ];
    }
}
