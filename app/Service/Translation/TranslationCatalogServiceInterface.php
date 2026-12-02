<?php

namespace App\Service\Translation;

use App\Service\Translation\Dtos\TranslatableString;
use Illuminate\Support\Collection;

/**
 * The strings of one project that users may suggest translations for.
 */
interface TranslationCatalogServiceInterface
{
    public function getProject(): string;

    /**
     * The id of the newest suggestion the deployed lang files already contain; 0 when nothing was pulled yet.
     */
    public function getLastPulledSuggestionId(): int;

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
}
