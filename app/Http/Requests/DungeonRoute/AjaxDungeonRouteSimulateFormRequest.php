<?php

namespace App\Http\Requests\DungeonRoute;

use App\Http\Requests\Traits\AuthorizesDungeonRoute;
use App\Models\SimulationCraft\SimulationCraftRaidBuffs;
use App\Models\SimulationCraft\SimulationCraftRaidEventsOptions;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AjaxDungeonRouteSimulateFormRequest extends FormRequest
{
    use AuthorizesDungeonRoute;

    public function authorize(): Response
    {
        return $this->inspectDungeonRoute('view');
    }
    /**
     * @return array<string, array<int, string|Rule>|string|Rule>
     */
    public function rules(): array
    {
        return [
            'key_level' => 'required|int|max:40',
            'affix'     => 'array',
            'affix.*'   => [
                'required',
                Rule::in(
                    SimulationCraftRaidEventsOptions::ALL_AFFIXES,
                ),
            ],
            'raid_buffs_mask' => sprintf(
                'required|int|max:%d',
                2 ** (collect(SimulationCraftRaidBuffs::cases())->count()),
            ),
            'hp_percent'                     => 'required|int',
            'ranged_pull_compensation_yards' => 'required|int',
            'use_mounts'                     => 'in:0,1',
            'simulate_bloodlust_per_pull'    => sprintf('array|max:%d', config('keystoneguru.dungeon_route_limits.kill_zones')),
            'simulate_bloodlust_per_pull.*'  => 'int',
        ];
    }
}
