<?php

namespace App\Service\Translation;

use App\Service\Translation\Dtos\TranslatableString;
use App\Service\Translation\Dtos\TranslationProgress;
use Illuminate\Support\Collection;

/**
 * The strings of one project that users may suggest translations for.
 */
interface TranslationCatalogServiceInterface
{
    public function getProject(): string;

    /**
     * @return Collection<string, string> Locale (de_DE) => its native name.
     */
    public function getLocales(): Collection;

    /**
     * @return Collection<int, string> Group names, e.g. view_common.
     */
    public function getGroups(): Collection;

    /**
     * @return Collection<string, TranslatableString> Keyed by full translation key, in the source file's order.
     */
    public function getStrings(string $locale, string $group): Collection;

    public function getString(string $locale, string $key): ?TranslatableString;

    /**
     * @return Collection<string, TranslationProgress> Locale => its progress over every group.
     */
    public function getLocaleProgress(): Collection;

    /**
     * @return Collection<string, TranslationProgress> Group => the locale's progress in it; empty for an unknown locale.
     */
    public function getGroupProgress(string $locale): Collection;
}
