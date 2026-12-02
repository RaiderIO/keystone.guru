<?php

namespace App\Service\Translation\Dtos;

use App\Models\Translation\Enums\TranslationSuggestionStatus;
use App\Models\Translation\TranslationSuggestion;

final readonly class ReviewedTranslationSuggestion
{
    public function __construct(
        public TranslationSuggestion       $suggestion,
        /** The string as the lang files hold it today; null when its key is gone. */
        public ?TranslatableString         $translatableString,
        public TranslationSuggestionStatus $status,
    ) {
    }
}
