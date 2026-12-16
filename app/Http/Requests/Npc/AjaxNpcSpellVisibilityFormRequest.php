<?php

namespace App\Http\Requests\Npc;

use App\Models\Laratrust\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Override;

/**
 * Shows or hides one of an NPC's spells for that NPC only, as an admin decision npc:hideduplicatespells keeps.
 */
class AjaxNpcSpellVisibilityFormRequest extends FormRequest
{
    #[Override]
    public function authorize(): bool
    {
        return $this->user()?->hasRole(Role::ROLE_ADMIN) ?? false;
    }

    /**
     * @return array<string, array<int, string|Rule>|string|Rule>
     */
    public function rules(): array
    {
        return [
            'hidden_for_npc' => ['required', 'boolean'],
        ];
    }
}
