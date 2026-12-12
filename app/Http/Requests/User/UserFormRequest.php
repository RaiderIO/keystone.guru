<?php

namespace App\Http\Requests\User;

use App\Models\Mapping\MapFacadeStyle;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UserFormRequest extends FormRequest
{
    /**
     * A user may only ever update their own settings.
     */
    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('update', $this->getTargetUser());
    }

    /**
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

    public function getTargetUser(): User
    {
        return once(fn(): User => User::query()->where('public_key', $this->route('publicKey'))->firstOrFail());
    }
}
