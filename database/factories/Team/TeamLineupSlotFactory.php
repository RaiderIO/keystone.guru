<?php

namespace Database\Factories\Team;

use App\Models\CharacterClassSpecialization;
use App\Models\Team\TeamLineupSlot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TeamLineupSlot>
 */
class TeamLineupSlotFactory extends Factory
{
    protected $model = TeamLineupSlot::class;

    /**
     * Define the model's default state: a tank nobody is linked to. Pass the `team_lineup_id`.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $specialization = CharacterClassSpecialization::query()
            ->whereIn('specialization_id', CharacterClassSpecialization::TANK_SPECIALIZATION_IDS)
            ->firstOrFail();

        return [
            'position'                          => TeamLineupSlot::POSITION_TANK,
            'character_class_id'                => $specialization->character_class_id,
            'character_class_specialization_id' => $specialization->id,
            'user_id'                           => null,
        ];
    }
}
