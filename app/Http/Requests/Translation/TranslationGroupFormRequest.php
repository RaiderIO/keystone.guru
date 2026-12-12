<?php

namespace App\Http\Requests\Translation;

use Illuminate\Auth\Access\Response;
use Override;

/**
 * The strings of the group in the URL. A group not open for translation is not found.
 */
class TranslationGroupFormRequest extends TranslationLocaleFormRequest
{
    #[Override]
    public function authorize(): Response
    {
        $response = parent::authorize();
        if ($response->denied()) {
            return $response;
        }

        return $this->getTranslationCatalogService()->getGroups()->contains($this->getGroup()) ?
            Response::allow() :
            Response::denyAsNotFound();
    }

    /** @return array<string, mixed> */
    #[Override]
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

    public function getGroup(): string
    {
        return (string)$this->route('group');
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
