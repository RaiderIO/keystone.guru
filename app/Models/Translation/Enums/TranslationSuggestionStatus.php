<?php

namespace App\Models\Translation\Enums;

enum TranslationSuggestionStatus: string
{
    /** Waiting to be pulled into the lang files */
    case Pending = 'pending';

    /** Not pulled, and its English source changed or disappeared since it was submitted */
    case Outdated = 'outdated';

    /** Already pulled into the lang files of the deployed code */
    case Pulled = 'pulled';
}
