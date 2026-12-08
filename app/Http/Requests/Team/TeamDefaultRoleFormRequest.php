<?php

namespace App\Http\Requests\Team;

use App\Models\Team\TeamUserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * User wants to change the default role of the team
 */
class TeamDefaultRoleFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }    /**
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
