<?php

namespace App\Http\Requests\Tag;

use App\Models\Laratrust\Role;
use App\Models\Tags\Tag;
use App\Rules\ValidUtf8Rule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class APITagUpdateFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        /** @var Tag $tag */
        $tag = $this->route('tag');

        return ($this->user()?->hasRole(Role::ROLE_ALL) ?? false) &&
            Gate::forUser($this->user())->allows('editAll', $tag);
    }

    /** @return array<string, array<int, string|ValidUtf8Rule>|string> */
    public function rules(): array
    {
        return [
            'name'  => ['required', 'string', new ValidUtf8Rule(), 'max:255'],
            'color' => [
                'required',
                'string',
                'max:255',
                'regex:/^#([a-f0-9]{6}|[a-f0-9]{3})$/i',
            ],
        ];
    }
}
