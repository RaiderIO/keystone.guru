<?php

namespace App\Http\Requests\Floor;

use App\Models\Laratrust\Role;
use Auth;
use Illuminate\Foundation\Http\FormRequest;

class FloorFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Auth::user()?->hasRole(Role::ROLE_ADMIN) ?? false;
    }
    /**
     * Determine if the user is authorized to make this request.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'active'            => $this->input('active', 0),
            'default'           => $this->input('default', 0),
            'facade'            => $this->input('facade', 0),
            'facade_navigation' => $this->input('facade_navigation', 0),
            'display_order'     => $this->input('display_order') ?? 0,
        ]);
    }

    /** @return array<string, array<int, string>|string> */
    public function rules(): array
    {
        return [
            'active' => [
                'nullable',
                'bool',
            ],
            'default' => [
                'nullable',
                'bool',
            ],
            'facade' => [
                'nullable',
                'bool',
            ],
            'facade_navigation' => [
                'nullable',
                'bool',
            ],
            'map_name' => [
                'nullable',
                'string',
            ],
            'name' => [
                'required',
                'string',
            ],
            'index' => [
                'required',
                'integer',
            ],
            'display_order' => [
                'required',
                'integer',
                'min:0',
                'max:65535',
            ],
            'mdt_sub_level' => [
                'nullable',
                'integer',
            ],
            'ui_map_id' => [
                'required',
                'integer',
            ],
            'min_enemy_size' => [
                'nullable',
                'integer',
            ],
            'max_enemy_size' => [
                'nullable',
                'integer',
            ],
            'enemy_engagement_max_range' => [
                'nullable',
                'integer',
            ],
            'enemy_engagement_max_range_patrols' => [
                'nullable',
                'integer',
            ],
            'percentage_display_zoom' => [
                'nullable',
                'integer',
            ],
            'zoom_max' => [
                'nullable',
                'integer',
            ],
            'enemy_pack_margin' => [
                'nullable',
                'numeric',
                'min:0',
                'max:50',
            ],
        ];
    }
}
