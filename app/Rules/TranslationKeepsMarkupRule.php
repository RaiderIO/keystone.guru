<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates that a translation carries exactly the `:placeholders`, HTML tags and plural separators of the text
 * it translates. Translations are rendered unescaped wherever their source is, so a tag the source does not have -
 * or one with another attribute - would be markup a visitor wrote.
 */
class TranslationKeepsMarkupRule implements ValidationRule
{
    public function __construct(
        private readonly string $source,
    ) {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $translation = (string)$value;

        if ($this->placeholders($translation) !== $this->placeholders($this->source)) {
            $fail(__('rules.translation_keeps_markup_rule.placeholders', [
                'placeholders' => implode(', ', array_unique($this->placeholders($this->source))),
            ]));

            return;
        }

        if (
            $this->tags($translation) !== $this->tags($this->source)
            || substr_count($translation, '<') !== substr_count($this->source, '<')
            || substr_count($translation, '>') !== substr_count($this->source, '>')
        ) {
            $fail(__('rules.translation_keeps_markup_rule.tags'));

            return;
        }

        if (substr_count($translation, '|') !== substr_count($this->source, '|')) {
            $fail(__('rules.translation_keeps_markup_rule.plural_forms'));
        }
    }

    /**
     * @return array<int, string> Sorted, so two texts using the same placeholders in another order compare equal.
     */
    private function placeholders(string $text): array
    {
        preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', $text, $matches);

        $placeholders = $matches[0];
        sort($placeholders);

        return $placeholders;
    }

    /**
     * @return array<int, string>
     */
    private function tags(string $text): array
    {
        preg_match_all('/<[^<>]*>/', $text, $matches);

        $tags = $matches[0];
        sort($tags);

        return $tags;
    }
}
