<?php

namespace App\Http\Requests\Team;

use App\Http\Requests\Team\Concerns\ResolvesCurrentSeason;
use App\Models\Team\TeamLineup;
use App\Service\Team\Enums\TeamAssignedRouteRefusal;
use Illuminate\Validation\Rule;
use Override;

/**
 * Creates a lineup, with a copy of the assigned routes of another one when that is given.
 */
class TeamLineupCreateFormRequest extends TeamLineupFormRequest
{
    use ResolvesCurrentSeason;

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'routes_from_lineup_id' => ['nullable', 'integer', Rule::exists(TeamLineup::class, 'id')->where('team_id', $this->getTeam()->id)],
        ]);
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    public function messages(): array
    {
        return [
            'routes_from_lineup_id.exists' => TeamAssignedRouteRefusal::LineupNotInTeam->getMessage(),
        ];
    }

    /**
     * The lineup whose assigned routes the new one starts with.
     */
    public function getRoutesFromLineup(): ?TeamLineup
    {
        return $this->filled('routes_from_lineup_id')
            ? once(fn(): TeamLineup => $this->getTeam()->lineups()->findOrFail($this->integer('routes_from_lineup_id')))
            : null;
    }
}
