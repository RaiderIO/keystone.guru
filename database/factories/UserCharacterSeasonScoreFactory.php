<?php

namespace Database\Factories;

use App\Models\Season;
use App\Models\UserCharacter;
use App\Models\UserCharacterSeasonScore;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserCharacterSeasonScore>
 */
class UserCharacterSeasonScoreFactory extends Factory
{
    protected $model = UserCharacterSeasonScore::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_character_id' => UserCharacter::factory(),
            'season_id'         => Season::SEASON_MIDNIGHT_S2,
            'score'             => 2500.5,
            'color'             => '#a335ee',
        ];
    }
}
