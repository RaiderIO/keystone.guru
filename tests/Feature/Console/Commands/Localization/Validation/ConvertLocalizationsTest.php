<?php

namespace Tests\Feature\Console\Commands\Localization\Validation;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Localization')]
#[Group(Tier::FULL)]
final class ConvertLocalizationsTest extends PublicTestCase
{
    private const array LOCALES = [
        'de_DE',
        'en_US',
        'es_ES',
        'es_MX',
        'fr_FR',
        'it_IT',
        'ko_KR',
        'pt_BR',
        'ru_RU',
        'uk_UA',
        'zh_CN',
        'zh_TW',
    ];

    #[Test]
    public function handle_givenInstalledTranslations_returnsEveryFrameworkMessageForEachLocale(): void
    {
        // Arrange
        $langPath = sprintf('%s/convert-localizations-test-%s', sys_get_temp_dir(), uniqid());
        foreach (self::LOCALES as $locale) {
            File::ensureDirectoryExists(sprintf('%s/%s', $langPath, $locale));
        }

        $frameworkMessages = File::getRequire(base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'));
        unset($frameworkMessages['custom'], $frameworkMessages['attributes']);
        $expectedKeys = array_keys(Arr::dot($frameworkMessages));

        try {
            $this->app->useLangPath($langPath);

            // Act
            $this->artisan('localization:validation-convert')->assertExitCode(0);

            // Assert
            $exported = [];
            foreach (self::LOCALES as $locale) {
                $exported[$locale] = Arr::dot(File::getRequire(sprintf('%s/%s/validation.php', $langPath, $locale)));
                $this->assertSame([], array_values(array_diff($expectedKeys, array_keys($exported[$locale]))), $locale);
            }

            $this->assertSame($frameworkMessages['between']['array'], $exported['en_US']['between.array']);
            $this->assertStringContainsString('akzeptiert', $exported['de_DE']['accepted']);
            $this->assertArrayNotHasKey('custom.attribute-name.rule-name', $exported['en_US']);
        } finally {
            File::deleteDirectory($langPath);
        }
    }
}
