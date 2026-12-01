<?php

namespace Tests\Unit\App\Rules;

use App\Rules\TranslationKeepsMarkupRule;
use Illuminate\Translation\PotentiallyTranslatedString;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('Rules')]
final class TranslationKeepsMarkupRuleTest extends TestCase
{
    #[Test]
    #[DataProvider('validate_givenTranslationKeepingTheMarkup_passesProvider')]
    public function validate_givenTranslationKeepingTheMarkup_passes(string $source, string $translation): void
    {
        // Arrange
        $rule = new TranslationKeepsMarkupRule($source);

        // Act
        $message = $this->validate($rule, $translation);

        // Assert
        $this->assertNull($message);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function validate_givenTranslationKeepingTheMarkup_passesProvider(): array
    {
        return [
            'plain text'             => ['Developer', 'Entwickler'],
            'placeholders reordered' => [':count routes by :name', 'Von :name: :count Routen'],
            'tags kept'              => ['Read the <a href="/terms">terms</a>', 'Lies die <a href="/terms">Bedingungen</a>'],
            'plural forms kept'      => [':count route|:count routes', ':count Route|:count Routen'],
            'time is no placeholder' => ['Resets at 10:30', 'Wird jeden Morgen zurückgesetzt'],
        ];
    }

    #[Test]
    #[DataProvider('validate_givenTranslationChangingTheMarkup_failsProvider')]
    public function validate_givenTranslationChangingTheMarkup_fails(string $source, string $translation, string $expectedMessageKey): void
    {
        // Arrange
        $rule = new TranslationKeepsMarkupRule($source);

        // Act
        $message = $this->validate($rule, $translation);

        // Assert
        $this->assertSame(__($expectedMessageKey, ['placeholders' => ':count, :name']), $message);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function validate_givenTranslationChangingTheMarkup_failsProvider(): array
    {
        $placeholders = 'rules.translation_keeps_markup_rule.placeholders';
        $tags         = 'rules.translation_keeps_markup_rule.tags';
        $pluralForms  = 'rules.translation_keeps_markup_rule.plural_forms';

        return [
            'placeholder dropped'   => [':count routes by :name', ':count Routen', $placeholders],
            'placeholder renamed'   => [':count routes by :name', ':count Routen von :naam', $placeholders],
            'placeholder recased'   => [':count routes by :name', ':count Routen von :Name', $placeholders],
            'placeholder added'     => [':count routes by :name', ':count Routen von :name :name', $placeholders],
            'tag added'             => ['Read the terms', 'Lies die <b>Bedingungen</b>', $tags],
            'tag dropped'           => ['Read the <b>terms</b>', 'Lies die Bedingungen', $tags],
            'attribute changed'     => ['Read the <a href="/terms">terms</a>', 'Lies die <a href="https://evil.example">Bedingungen</a>', $tags],
            'attribute added'       => ['Read the <b>terms</b>', 'Lies die <b onclick="x()">Bedingungen</b>', $tags],
            'unclosed tag added'    => ['Read the <b>terms</b>', 'Lies die <b>Bedingungen</b><img src=x onerror=x() ', $tags],
            'stray closing bracket' => ['Read the terms', 'Lies die Bedingungen>', $tags],
            'plural form dropped'   => ['route|routes', 'Routen', $pluralForms],
            'plural form added'     => ['Routes', 'Route|Routen', $pluralForms],
        ];
    }

    private function validate(TranslationKeepsMarkupRule $rule, string $translation): ?string
    {
        $message = null;
        $rule->validate('suggestion', $translation, function (string $failure) use (&$message): PotentiallyTranslatedString {
            $message = $failure;

            return new PotentiallyTranslatedString($failure, app('translator'));
        });

        return $message;
    }
}
