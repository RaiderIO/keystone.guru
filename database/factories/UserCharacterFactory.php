<?php

namespace Database\Factories;

use App\Models\CharacterClass;
use App\Models\CharacterRace;
use App\Models\Faction;
use App\Models\GameServerRegion;
use App\Models\UserBattleNetAccount;
use App\Models\UserCharacter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserCharacter>
 */
class UserCharacterFactory extends Factory
{
    protected $model = UserCharacter::class;

    /**
     * Define the model's default state: a private human warrior on the account of a fresh user.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_battle_net_account_id' => UserBattleNetAccount::factory(),
            'user_id'                    => static fn(array $attributes) => UserBattleNetAccount::query()
                ->whereKey($attributes['user_battle_net_account_id'])->firstOrFail()->user_id,
            'game_server_region_id' => GameServerRegion::ALL[GameServerRegion::EUROPE],
            'blizzard_character_id' => $this->faker->unique()->numberBetween(2 ** 32, 2 ** 48), // above 32 bits on purpose
            'realm_slug'            => 'tarren-mill',
            'realm_name'            => 'Tarren Mill',
            'name'                  => $this->faker->firstName(),
            'character_class_id'    => static fn() => CharacterClass::query()
                ->where('key', CharacterClass::CHARACTER_CLASS_WARRIOR)->firstOrFail()->id,
            'character_race_id' => static fn() => CharacterRace::query()
                ->where('key', CharacterRace::CHARACTER_RACE_HUMAN)->firstOrFail()->id,
            'faction_id'     => Faction::ALL[Faction::FACTION_ALLIANCE],
            'level'          => 90,
            'public_user_id' => null,
            'synced_at'      => now(),
        ];
    }

    public function forAccount(UserBattleNetAccount $userBattleNetAccount): self
    {
        return $this->state(fn() => [
            'user_battle_net_account_id' => $userBattleNetAccount->id,
            'user_id'                    => $userBattleNetAccount->user_id,
        ]);
    }

    /** The character its owner chose to show publicly. */
    public function shownPublicly(): self
    {
        return $this->state(fn() => [
            'public_user_id' => static fn(array $attributes) => $attributes['user_id'],
        ]);
    }
}
