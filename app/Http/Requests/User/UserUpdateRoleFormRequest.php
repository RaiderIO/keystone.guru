<?php

namespace App\Http\Requests\User;

use App\Models\Laratrust\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UserUpdateRoleFormRequest extends FormRequest
{
    /**
     * The route already sits behind the admin middleware group; passedValidation() runs UserPolicy::makeRole.
     */
    public function authorize(): bool
    {
        return true;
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

    /**
     * UserPolicy::makeRole keeps granting and revoking admin to the super admins. It compares role names exactly,
     * while the exists rule and role() match case-insensitively under the column's collation, so it gets the
     * resolved role's name rather than the input.
     */
    protected function passedValidation(): void
    {
        /** @var User $user */
        $user = $this->route('user');

        Gate::forUser($this->user())->authorize('makeRole', [$user, $this->role()->name]);
    }

    public function role(): Role
    {
        return once(fn() => Role::query()->where('name', $this->validated('role'))->firstOrFail());
    }
}
