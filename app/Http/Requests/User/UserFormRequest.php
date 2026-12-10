<?php

namespace App\Http\Requests\User;

use App\Models\Mapping\MapFacadeStyle;
use App\Models\User;
use Auth;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Auth::check();
    }    /**
     * @return array<string, array<int, string|Rule>|string|Rule>
     */
    public function rules(): array
    {
        return [
            'map_facade_style' => [
                'sometimes',
                'required',
                Rule::enum(MapFacadeStyle::class),
            ],
            'kill_zone_path_weight' => [
                'sometimes',
                'required',
                'integer',
                'between:1,5',
            ],
            'kill_zone_path_walked' => [
                'sometimes',
                'required',
                'boolean',
            ],
        ];
    }
}
