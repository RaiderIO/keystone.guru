<?php

namespace App\Service\Translation;

use App\Service\Cache\Traits\RemembersToFile;
use App\Service\Translation\Dtos\TranslatableString;
use App\Service\Translation\Dtos\TranslationProgress;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Translation\Translator;

class TranslationCatalogService implements TranslationCatalogServiceInterface
{
    use RemembersToFile;

    private const int PROGRESS_CACHE_TTL = 86400;

    public function __construct(
        private readonly Translator $translator,
    ) {
    }

    public function getProject(): string
    {
        return config('keystoneguru.translations.project');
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

        return $this->loadStrings($locale, $group);
    }

    public function getString(string $locale, string $key): ?TranslatableString
    {
        return $this->getStrings($locale, Str::before($key, '.'))->get($key);
    }

    /**
     * {@inheritDoc}
     */
    public function getLocaleProgress(): Collection
    {
        return collect($this->getProgress())->map(
            static fn(array $groups) => collect($groups)->reduce(
                static fn(TranslationProgress $carry, TranslationProgress $progress) => $carry->add($progress),
                new TranslationProgress(0, 0, 0),
            ),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function getGroupProgress(string $locale): Collection
    {
        return collect($this->getProgress()[$locale] ?? []);
    }

    /**
     * Reads every group of every locale, so it is cached per release and lang path.
     *
     * @return array<string, array<string, TranslationProgress>> Locale => group => progress.
     */
    private function getProgress(): array
    {
        $key = sprintf(
            'translation_progress:%s:%s',
            file_get_contents(base_path('version')) ?: 'unknown',
            md5(lang_path()),
        );

        /** @var array<string, array<string, array{int, int, int}>> $counts */
        $counts = once(fn() => $this->rememberLocal($key, self::PROGRESS_CACHE_TTL, fn(): array => $this->countProgress()));

        return array_map(
            static fn(array $groups) => array_map(
                static fn(array $count) => new TranslationProgress(...$count),
                $groups,
            ),
            $counts,
        );
    }

    /**
     * @return array<string, array<string, array{int, int, int}>> Locale => group => [total, human, AI only].
     */
    private function countProgress(): array
    {
        $groups = $this->getGroups();

        return $this->getLocales()
            ->keys()
            ->mapWithKeys(fn(string $locale) => [
                $locale => $groups->mapWithKeys(function (string $group) use ($locale) {
                    $strings = $this->loadStrings($locale, $group);

                    return [
                        $group => [
                            $strings->count(),
                            $strings->filter(static fn(TranslatableString $string) => $string->translation !== '')->count(),
                            $strings->filter(static fn(TranslatableString $string) => $string->translation === '' && $string->aiTranslation !== '')->count(),
                        ],
                    ];
                })->all(),
            ])
            ->all();
    }

    /**
     * @return Collection<string, TranslatableString>
     */
    private function loadStrings(string $locale, string $group): Collection
    {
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
