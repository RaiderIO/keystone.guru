<?php

namespace App\Http\Requests;

use App\Models\Laratrust\Role;
use Illuminate\Foundation\Http\FormRequest;

class UserReportFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasRole(Role::ROLE_ALL) ?? false;
    }

    /** @return array<string, array<int, string>|string> */
    public function rules(): array
    {
        return [
            'category'   => 'required|max:255',
            'contact_ok' => 'bool',
            'message'    => 'required|max:1000',
        ];
    }
}
