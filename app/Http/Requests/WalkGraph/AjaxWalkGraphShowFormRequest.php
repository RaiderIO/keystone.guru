<?php

namespace App\Http\Requests\WalkGraph;

use App\Models\Laratrust\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Every walked segment with its run count is mapping-editor data: only admins may read it. The walkable area outline
 * the public maps draw comes from the area endpoint instead.
 */
class AjaxWalkGraphShowFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasRole(Role::ROLE_ADMIN);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [];
    }
}
