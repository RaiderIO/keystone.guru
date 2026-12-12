<?php

namespace App\Http\Requests\Team;

use App\Models\Team;
use App\Models\Team\TeamUserRole;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * User wants to change the default role of the team
 */
class TeamDefaultRoleFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): Response
    {
        /** @var Team $team */
        $team = $this->route('team');

        return Gate::forUser($this->user())->inspect('change-default-role', $team);
    }

    /**
     * @return array<string, array<int, string|Rule>|string|Rule>
     */
    public function rules(): array
    {
        return [
            'default_role' => [
                'required',
                Rule::enum(TeamUserRole::class),
            ],
        ];
    }

    public function defaultRole(): TeamUserRole
    {
        return TeamUserRole::from($this->validated('default_role'));
    }
}
