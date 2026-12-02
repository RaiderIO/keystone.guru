<?php

namespace App\Http\Requests;

use App\Models\Translation\Enums\TranslationSuggestionStatus;
use App\Service\Translation\TranslationCatalogServiceInterface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminToolsTranslationSuggestionIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(TranslationCatalogServiceInterface $translationCatalogService): array
    {
        return [
            'locale' => [
                'nullable',
                'string',
                Rule::in($translationCatalogService->getLocales()->keys()->all()),
            ],
            'group' => [
                'nullable',
                'string',
                Rule::in($translationCatalogService->getGroups()->all()),
            ],
            'status' => [
                'nullable',
                Rule::enum(TranslationSuggestionStatus::class),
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
            'locale.in' => __('validation.custom.translation_suggestion_filter.locale'),
            'group.in'  => __('validation.custom.translation_suggestion_filter.group'),
            'status.*'  => __('validation.custom.translation_suggestion_filter.status'),
        ];
    }

    public function locale(): ?string
    {
        return $this->validated('locale');
    }

    public function group(): ?string
    {
        return $this->validated('group');
    }

    public function status(): ?TranslationSuggestionStatus
    {
        return once(fn(): ?TranslationSuggestionStatus => TranslationSuggestionStatus::tryFrom((string)$this->validated('status')));
    }

    public function page(): int
    {
        return (int)($this->validated('page') ?? 1);
    }
}
