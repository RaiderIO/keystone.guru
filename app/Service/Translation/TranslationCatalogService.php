<?php

namespace App\Service\Translation;

use App\Service\Translation\Dtos\TranslatableString;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Translation\Translator;

class TranslationCatalogService implements TranslationCatalogServiceInterface
{
    public function __construct(
        private readonly Translator $translator,
    ) {
    }

    public function getProject(): string
    {
        return config('keystoneguru.translations.project');
    }

    public function getLastPulledSuggestionId(): int
    {
        $path = base_path(config('keystoneguru.translations.last_pulled_id_path'));

        return File::exists($path) ? (int)trim(File::get($path)) : 0;
    }

    /**
     * {@inheritDoc}
     */
    public function getLocales(): Collection
    {
        $excludedLocales = config('keystoneguru.translations.excluded_locales');

        /** @var array<int, array{long: string, native: string, ai?: bool}> $languages */
        $languages = config('language.all');

        return collect($languages)
            ->reject(static fn(array $language) => ($language['ai'] ?? false) || in_array($language['long'], $excludedLocales, true))
            ->mapWithKeys(static fn(array $language) => [$language['long'] => $language['native']]);
    }

    /**
     * {@inheritDoc}
     */
    public function getGroups(): Collection
    {
        $excludedGroups = config('keystoneguru.translations.excluded_groups');

        return collect(File::files(lang_path($this->getSourceLocale())))
            ->filter(static fn($file) => $file->getExtension() === 'php')
            ->map(static fn($file) => $file->getBasename('.php'))
            ->reject(static fn(string $group) => in_array($group, $excludedGroups, true))
            ->sort()
            ->values();
    }

    /**
     * {@inheritDoc}
     */
    public function getStrings(string $locale, string $group): Collection
    {
        if (!$this->getLocales()->has($locale) || !$this->getGroups()->contains($group)) {
            return collect();
        }

        $translations   = Arr::dot($this->loadGroup($locale, $group));
        $aiTranslations = Arr::dot($this->loadGroup(sprintf('%s_ai', $locale), $group));

        /** @var Collection<string, TranslatableString> $result */
        $result = collect(Arr::dot($this->loadGroup($this->getSourceLocale(), $group)))
            ->filter(static fn(mixed $source) => is_string($source) && $source !== '')
            ->mapWithKeys(static function (string $source, string|int $key) use ($group, $translations, $aiTranslations) {
                $translation   = $translations[$key] ?? '';
                $aiTranslation = $aiTranslations[$key] ?? '';
                $fullKey       = sprintf('%s.%s', $group, $key);

                return [
                    $fullKey => new TranslatableString(
                        $fullKey,
                        $source,
                        is_string($translation) ? $translation : '',
                        is_string($aiTranslation) ? $aiTranslation : '',
                    ),
                ];
            });

        return $result;
    }

    public function getString(string $locale, string $key): ?TranslatableString
    {
        return $this->getStrings($locale, Str::before($key, '.'))->get($key);
    }

    private function getSourceLocale(): string
    {
        return config('app.fallback_locale');
    }

    /**
     * @return array<string|int, mixed>
     */
    private function loadGroup(string $locale, string $group): array
    {
        return $this->translator->getLoader()->load($locale, $group);
    }
}
