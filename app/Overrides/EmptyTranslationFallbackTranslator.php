<?php

namespace App\Overrides;

use Illuminate\Support\Str;
use Illuminate\Translation\Translator as BaseTranslator;
use Override;

/**
 * Treats an empty string in a non-fallback locale as a missing translation, so `__()` falls back to the
 * fallback locale (en_US) instead of rendering a blank.
 *
 * The locale files carry `''` for every key a locale has no translation for yet: the game-data syncs
 * (NPC, spell and zone names) write one for anything Wowhead does not know in that language, and the
 * translation pipeline adds one for every new key. Laravel only falls back on a *missing* key, never on
 * an empty one.
 *
 * A locale with an AI sibling (`de_DE` and `de_DE_ai`) tries that sibling before the fallback locale,
 * for a missing key as much as for an empty one.
 *
 * An empty string stays an empty string when the fallback locale has no value for the key either, so a
 * key that was blank before never turns into the raw key.
 */
class EmptyTranslationFallbackTranslator extends BaseTranslator
{
    /** @var array<string, string> Locale => the AI locale it falls back to before the fallback locale. */
    private array $aiLocales = [];

    /**
     * @param array<string, string> $aiLocales
     */
    public function setAiLocales(array $aiLocales): void
    {
        $this->aiLocales = $aiLocales;
    }

    /**
     * @param  string                     $key
     * @param  array<string, mixed>       $replace
     * @param  string|null                $locale
     * @param  bool                       $fallback
     * @return string|array<mixed, mixed>
     */
    #[Override]
    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        $locale = $locale ?: $this->locale;

        if (!$fallback || $locale === $this->fallback) {
            return parent::get($key, $replace, $locale, $fallback);
        }

        $aiLocale = $this->aiLocales[$locale] ?? null;
        if ($aiLocale !== null) {
            $ownLine = parent::get($key, $replace, $locale, false);
            $aiLine  = parent::get($key, $replace, $aiLocale, false);

            if (is_array($ownLine) && is_array($aiLine)) {
                return $this->fillEmptyLines($ownLine, $aiLine);
            }

            if ($this->isUntranslated($ownLine, $key) && !$this->isUntranslated($aiLine, $key)) {
                return $aiLine;
            }
        }

        $line = parent::get($key, $replace, $locale, true);
        if ($line !== '') {
            return $line;
        }

        $fallbackLine = parent::get($key, $replace, $this->fallback, false);

        return $this->isUntranslated($fallbackLine, $key) ? $line : $fallbackLine;
    }

    /**
     * @param  string      $key
     * @param  string|null $locale
     * @return string
     */
    #[Override]
    protected function localeForChoice($key, $locale)
    {
        $locale   = $locale ?: $this->locale;
        $aiLocale = $this->aiLocales[$locale] ?? null;

        if ($aiLocale !== null && !$this->hasForLocale($key, $locale) && $this->hasForLocale($key, $aiLocale)) {
            return $aiLocale;
        }

        return parent::localeForChoice($key, $locale);
    }

    /**
     * A key the locale lacks comes back from the parent as the key itself.
     *
     * @param string|array<mixed, mixed> $line
     */
    private function isUntranslated(string|array $line, string $key): bool
    {
        return $line === '' || $line === $key;
    }

    /**
     * @param  array<mixed, mixed> $lines
     * @param  array<mixed, mixed> $aiLines
     * @return array<mixed, mixed>
     */
    private function fillEmptyLines(array $lines, array $aiLines): array
    {
        foreach ($aiLines as $key => $aiLine) {
            $line = $lines[$key] ?? '';

            if (is_array($line) && is_array($aiLine)) {
                $lines[$key] = $this->fillEmptyLines($line, $aiLine);
            } elseif ($line === '') {
                $lines[$key] = $aiLine;
            }
        }

        return $lines;
    }

    /**
     * @param array<int, array{long: string, ai?: bool}> $languages The `language.all` config entries.
     */
    public static function fromTranslator(BaseTranslator $translator, array $languages = []): self
    {
        $result = new self($translator->getLoader(), $translator->getLocale());
        $result->setFallback($translator->getFallback());
        $result->setAiLocales(self::resolveAiLocales($languages));

        return $result;
    }

    /**
     * @param  array<int, array{long: string, ai?: bool}> $languages
     * @return array<string, string>
     */
    private static function resolveAiLocales(array $languages): array
    {
        $locales = array_column($languages, 'long');

        $aiLocales = [];
        foreach ($languages as $language) {
            $locale = Str::replaceEnd('_ai', '', $language['long']);

            if (($language['ai'] ?? false) && $locale !== $language['long'] && in_array($locale, $locales, true)) {
                $aiLocales[$locale] = $language['long'];
            }
        }

        return $aiLocales;
    }
}
