<?php

namespace App\Http\Requests\Team;

use App\Models\Team\TeamUserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * User wants to change the role of another user in the team
 */
class TeamChangeRoleFormRequest extends FormRequest
{
    /**
     * TeamMemberServiceInterface::changeRole() authorizes the change: the policy reads the team's roles, so the check
     * only holds under the team's row lock.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string|Rule>|string|Rule>
     */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'exists:users,name'],
            'role'     => ['required', 'string', Rule::enum(TeamUserRole::class)],
        ];
    }

    public function targetUser(): User
    {
        return once(fn() => User::where('name', $this->validated('username'))->firstOrFail());
    }

    public function role(): TeamUserRole
    {
        return TeamUserRole::from($this->validated('role'));
    }
}
