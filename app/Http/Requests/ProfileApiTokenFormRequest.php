<?php

namespace App\Http\Requests;

use App\Rules\ValidUtf8Rule;
use App\Service\User\ApiTokenScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileApiTokenFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name'     => ['required', 'string', new ValidUtf8Rule(), 'max:100'],
            'scopes'   => ['required', 'array', 'min:1'],
            'scopes.*' => ['required', 'string', 'distinct', Rule::in(ApiTokenScope::availableTo($this->user()))],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'scopes.required' => __('validation.custom.profile_api_token_scopes.required'),
            'scopes.min'      => __('validation.custom.profile_api_token_scopes.required'),
            'scopes.*.in'     => __('validation.custom.profile_api_token_scopes.not_allowed'),
        ];
    }
}
