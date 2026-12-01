<?php

namespace App\Service\Translation\Dtos;

final readonly class TranslatableString
{
    public function __construct(
        /** Full translation key, group included: view_common.layout.footer.developer */
        public string $key,
        public string $source,
        /** What the human locale holds for the key; empty when nobody translated it yet. */
        public string $translation,
        /** What the locale's AI sibling holds for the key; empty when there is none. */
        public string $aiTranslation,
    ) {
    }

    /**
     * The id of this string's row on the page listing its group.
     */
    public function anchor(): string
    {
        return sprintf('string-%s', md5($this->key));
    }

    /**
     * The text a visitor of the locale is shown today, short of the English fallback.
     */
    public function currentTranslation(): string
    {
        return $this->translation !== '' ? $this->translation : $this->aiTranslation;
    }
}
