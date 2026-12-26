<?php

namespace App\Http\Requests\Translation;

use App\Rules\TranslationKeepsMarkupRule;
use App\Rules\ValidUtf8Rule;
use App\Service\Translation\Dtos\TranslatableString;
use App\Service\Translation\TranslationCatalogServiceInterface;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TranslationSuggestionFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $translatableString = $this->findTranslatableString();

        return [
            'locale' => [
                'required',
                'string',
                Rule::in($this->catalog()->getLocales()->keys()),
            ],
            'key' => [
                'required',
                'string',
                'max:255',
                static function (string $attribute, mixed $value, Closure $fail) use ($translatableString): void {
                    if ($translatableString === null) {
                        $fail(__('validation.custom.translation_key.exists'));
                    }
                },
            ],
            'suggestion' => array_merge([
                'required',
                'string',
                new ValidUtf8Rule(),
                sprintf('max:%d', config('keystoneguru.translations.max_suggestion_length')),
            ], $translatableString === null ? [] : [new TranslationKeepsMarkupRule($translatableString->source)]),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'locale.in'           => __('validation.custom.translation_locale.in'),
            'suggestion.required' => __('validation.custom.translation_suggestion.required'),
            'suggestion.max'      => __('validation.custom.translation_suggestion.max'),
        ];
    }

    public function translatableString(): TranslatableString
    {
        $this->validated();

        /** @var TranslatableString $translatableString */
        $translatableString = $this->findTranslatableString();

        return $translatableString;
    }

    private function findTranslatableString(): ?TranslatableString
    {
        return once(function (): ?TranslatableString {
            $locale = $this->input('locale');
            $key    = $this->input('key');

            if (!is_string($locale) || !is_string($key)) {
                return null;
            }

            return $this->catalog()->getString($locale, $key);
        });
    }

    private function catalog(): TranslationCatalogServiceInterface
    {
        return app(TranslationCatalogServiceInterface::class);
    }
}
