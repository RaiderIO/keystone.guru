<?php

namespace Database\Factories\Team;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Team\TeamAssignedRoute;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TeamAssignedRoute>
 */
class TeamAssignedRouteFactory extends Factory
{
    protected $model = TeamAssignedRoute::class;

    /**
     * Define the model's default state: a default of the team. Use forDungeonRoute() to fill in the rest.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'team_lineup_id' => null,
            'level_min'      => 2,
            'level_max'      => 20,
        ];
    }

    public function forDungeonRoute(DungeonRoute $dungeonRoute): static
    {
        return $this->state([
            'team_id'          => $dungeonRoute->team_id,
            'dungeon_id'       => $dungeonRoute->dungeon_id,
            'dungeon_route_id' => $dungeonRoute->id,
        ]);
    }
}
