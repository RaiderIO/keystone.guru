<?php

namespace App\Http\Requests\Tag;

use App\Rules\ValidUtf8Rule;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

class TagFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool|Response
    {
        return true;
    }

    /** @return array<string, array<int, string|ValidUtf8Rule>|string> */
    public function rules(): array
    {
        return [
            // Bit strange - but required with multiple forms existing on the profile page
            'tag_name_new' => ['required', 'string', new ValidUtf8Rule(), 'max:255'],
        ];
    }
}
