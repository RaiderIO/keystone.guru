<?php

namespace Database\Factories;

use App\Models\UserDungeonViewWeek;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<UserDungeonViewWeek>
 */
class UserDungeonViewWeekFactory extends Factory
{
    protected $model = UserDungeonViewWeek::class;

    /**
     * Define the model's default state: last week's views of the seeded admin user.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id'       => 1, // seeded admin user
            'week_start'    => now()->startOfWeek(Carbon::MONDAY)->subWeek()->toDateString(),
            'dungeon_id'    => $this->faker->numberBetween(1, 1000000),
            'views'         => $this->faker->numberBetween(1, 100),
            'routes_viewed' => 1,
        ];
    }
}
