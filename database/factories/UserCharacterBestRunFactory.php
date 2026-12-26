<?php

namespace Database\Factories;

use App\Models\Season;
use App\Models\SeasonDungeon;
use App\Models\UserCharacter;
use App\Models\UserCharacterBestRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserCharacterBestRun>
 */
class UserCharacterBestRunFactory extends Factory
{
    protected $model = UserCharacterBestRun::class;

    /**
     * Define the model's default state: a timed +10 of the season's first dungeon.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_character_id' => UserCharacter::factory(),
            'season_id'         => Season::SEASON_MIDNIGHT_S2,
            'dungeon_id'        => static fn(array $attributes) => SeasonDungeon::query()
                ->where('season_id', $attributes['season_id'])->orderBy('id')->firstOrFail()->dungeon_id,
            'key_level'    => 10,
            'completed_at' => now(),
        ];
    }
}
