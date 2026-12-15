<?php

namespace Database\Factories;

use App\Models\Season;
use App\Models\SeasonNpcWorthSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SeasonNpcWorthSetting>
 */
class SeasonNpcWorthSettingFactory extends Factory
{
    protected $model = SeasonNpcWorthSetting::class;

    public function definition(): array
    {
        return [
            'season_id'          => Season::SEASON_MIDNIGHT_S1,
            'key_level_brackets' => [2, 10, 17, 21],
        ];
    }
}
