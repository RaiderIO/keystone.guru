<?php

namespace App\Http\Requests\User;

use App\Models\Laratrust\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UserUpdateRoleFormRequest extends FormRequest
{
    /**
     * The route already sits behind the admin middleware group; UserPolicy::makeRole additionally keeps granting
     * and revoking admin to the super admins.
     */
    public function authorize(): Response|bool
    {
        $role = $this->input('role');
        // Validation rejects a missing or malformed role; the policy only takes a role name
        if (!is_string($role)) {
            return true;
        }

        /** @var User $user */
        $user = $this->route('user');

        return Gate::forUser($this->user())->inspect('makeRole', [$user, $role]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'role'  => ['required', 'string', Rule::exists(Role::class, 'name')],
            'grant' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'role.exists' => __('validation.custom.role.exists'),
        ];
    }

    public function grant(): bool
    {
        return $this->boolean('grant');
    }

    public function role(): Role
    {
        return once(fn() => Role::query()->where('name', $this->validated('role'))->firstOrFail());
    }
}
