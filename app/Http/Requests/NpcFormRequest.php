<?php

namespace App\Http\Requests;

use App\Models\Laratrust\Role;
use App\Models\Npc\Npc;
use Auth;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NpcFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Auth::user()?->hasRole(Role::ROLE_ADMIN) ?? false;
    }    /**
     * @return array<string, array<int, string|Rule>|string|Rule>
     */
    public function rules(): array
    {
        return [
            'id'                => 'required',
            'name'              => 'required',
            'game_version_id'   => ['required', 'integer', 'exists:game_versions,id'],
            'dungeon_ids'       => ['required', 'array', 'min:1'],
            'dungeon_ids.*'     => Rule::exists('dungeons', 'id'),
            'npc_type_id'       => Rule::exists('npc_types', 'id'),
            'npc_class_id'      => Rule::exists('npc_classes', 'id'),
            'classification_id' => [
                Rule::exists('npc_classifications', 'id'),
                'required',
            ],
            'aggressiveness'            => Rule::in(Npc::ALL_AGGRESSIVENESS),
            'level'                     => 'int|nullable',
            'dangerous'                 => 'bool',
            'truesight'                 => 'bool',
            'bursting'                  => 'bool',
            'bolstering'                => 'bool',
            'sanguine'                  => 'bool',
            'runs_away_in_fear'         => 'bool',
            'bolstering_whitelist_npcs' => 'array',
            'spells'                    => 'array',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'dungeon_ids.required' => __('validation.custom.npc_dungeon_ids.required'),
            'dungeon_ids.min'      => __('validation.custom.npc_dungeon_ids.required'),
        ];
    }
}
