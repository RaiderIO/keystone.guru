<?php

namespace App\Http\Requests\Team;

use Override;

/**
 * Changes an existing assigned route. Nothing has a default here: a client that leaves out the lineup would otherwise turn
 * the lineup's route into the team's default.
 */
class TeamAssignedRouteUpdateFormRequest extends TeamAssignedRouteFormRequest
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'team_lineup_id' => ['present', ...$this->teamLineupIdRules($this->getTeam())],
            'level_min'      => ['required', 'integer'],
            'level_max'      => ['required', 'integer'],
        ]);
    }
}
