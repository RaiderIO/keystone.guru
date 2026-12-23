<?php

namespace App\Http\Requests\Team;

use App\Models\Team\TeamLineup;
use Illuminate\Validation\Rule;
use Override;

/**
 * Puts all lineups of the team in a new order.
 */
class TeamLineupOrderFormRequest extends TeamManageAgreedRoutesFormRequest
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return [
            'lineups'   => ['required', 'list'],
            'lineups.*' => ['required', 'integer', 'distinct', Rule::exists(TeamLineup::class, 'id')->where('team_id', $this->getTeam()->id)],
        ];
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    public function messages(): array
    {
        return [
            'lineups.*.exists' => __('services.team.lineup.order_outdated'),
        ];
    }

    /**
     * @return array<int, int> First to last
     */
    public function getLineupIds(): array
    {
        return array_map(intval(...), $this->validated('lineups'));
    }
}
