<?php

namespace Database\Factories\Team;

use App\Models\Team\TeamLineup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * There is no Team factory: pass the `team_id`.
 *
 * @extends Factory<TeamLineup>
 */
class TeamLineupFactory extends Factory
{
    protected $model = TeamLineup::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->words(3, true),
        ];
    }
}
