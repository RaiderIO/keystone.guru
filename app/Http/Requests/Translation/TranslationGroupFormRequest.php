<?php

namespace App\Http\Requests\Translation;

use Illuminate\Foundation\Http\FormRequest;

class TranslationGroupFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'search' => [
                'nullable',
                'string',
                'max:100',
            ],
            'page' => [
                'nullable',
                'integer',
                'min:1',
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'search.max' => __('validation.custom.translation_search.max'),
        ];
    }

    /**
     * The trimmed search term, or null when the user is browsing the whole group.
     */
    public function search(): ?string
    {
        return once(function (): ?string {
            $search = trim((string)$this->validated('search'));

            return $search === '' ? null : $search;
        });
    }

    public function page(): int
    {
        return (int)($this->validated('page') ?? 1);
    }
}
