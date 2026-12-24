<?php

namespace App\Console\Commands\Localization\Validation;

use App\Console\Commands\Localization\Traits\ExportsTranslations;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ConvertLocalizations extends Command
{
    use ExportsTranslations;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'localization:validation-convert';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Converts all Validation localizations to translations Laravel understands. Run by hand after updating laravel-lang/lang.';

    /**
     * Execute the console command.
     *
     *
     * @throws Exception
     */
    public function handle(): void
    {
        /** @var array<string, string> $localeMapping */
        $localeMapping = [
            'de_DE' => 'de',
            'en_US' => 'en',
            'es_ES' => 'es',
            'es_MX' => 'es',
            'fr_FR' => 'fr',
            'it_IT' => 'it',
            'ko_KR' => 'ko',
            'pt_BR' => 'pt_BR',
            'ru_RU' => 'ru',
            'uk_UA' => 'uk',
            'zh_CN' => 'zh_CN',
            'zh_TW' => 'zh_TW',
        ];

        /** @var array<string, mixed> $englishMessages */
        $englishMessages = File::getRequire(base_path('vendor/laravel-lang/lang/source/framework/13.x/validation.php'));
        // Laravel's placeholder for per-attribute messages
        unset($englishMessages['custom']);

        foreach ($localeMapping as $locale => $localePath) {
            /** @var array<string, string>|null $translationsByEnglishText */
            $translationsByEnglishText = json_decode(
                File::get(
                    base_path(
                        sprintf('vendor/laravel-lang/library/locales/%s/default.json', $localePath),
                    ),
                ),
                true,
            );

            if ($translationsByEnglishText === null) {
                $this->error(sprintf('Invalid JSON in %s: %s', $localePath, json_last_error_msg()));
                continue;
            }

            $translations = $this->translateMessages($englishMessages, $translationsByEnglishText, $locale);

            if ($this->exportTranslations($locale, 'validation.php', $translations)) {
                $this->info(sprintf('Successfully converted %s.json', $locale));
            } else {
                $this->error(sprintf('Failed to convert %s.json', $locale));
            }
        }
    }

    /**
     * laravel-lang keys its translations by the English text, so every message is looked up by its English value.
     *
     * @param  array<string, mixed>  $englishMessages
     * @param  array<string, string> $translationsByEnglishText
     * @return array<string, mixed>
     */
    private function translateMessages(array $englishMessages, array $translationsByEnglishText, string $locale): array
    {
        $result = [];

        foreach ($englishMessages as $key => $message) {
            if (is_array($message)) {
                $result[$key] = $this->translateMessages($message, $translationsByEnglishText, $locale);
            } elseif (isset($translationsByEnglishText[$message])) {
                $result[$key] = $translationsByEnglishText[$message];
            } else {
                $this->warn(sprintf('No %s translation for "%s"', $locale, $message));
            }
        }

        return $result;
    }
}
