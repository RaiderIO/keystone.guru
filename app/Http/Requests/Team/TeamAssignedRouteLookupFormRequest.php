<?php

namespace App\Http\Requests\Team;

use App\Http\Requests\Team\Concerns\ResolvesTeamLineup;
use App\Models\Dungeon;
use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Any member of the team asks which route to run in a dungeon at a key level.
 */
class TeamAssignedRouteLookupFormRequest extends FormRequest
{
    use ResolvesTeamLineup;

    public function authorize(): bool
    {
        // edit resolves to TeamPolicy::edit, which is about opening the team's page
        return Gate::forUser($this->user())->allows('edit', $this->getTeam());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'dungeon_id'     => ['required', 'integer', Rule::exists(Dungeon::class, 'id')],
            'key_level'      => ['required', 'integer', 'min:1'],
            'team_lineup_id' => $this->teamLineupIdRules($this->getTeam()),
        ];
    }

    public function getTeam(): Team
    {
        /** @var Team */
        return $this->route('team');
    }
}
