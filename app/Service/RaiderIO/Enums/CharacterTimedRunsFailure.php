<?php

namespace App\Service\RaiderIO\Enums;

/**
 * Why Raider.IO gave no runs of a character that can be used.
 */
enum CharacterTimedRunsFailure: string
{
    /** Raider.IO does not know the character, as after a rename or transfer, or its profile is private there. */
    case NotFound = 'not_found';

    /** No answer, too many requests or an error on Raider.IO's side: it can work the next time. */
    case RequestFailed = 'request_failed';

    /** An answer we cannot read, or a refusal such as an invalid API key: it goes wrong until somebody changes something. */
    case Unusable = 'unusable';
}
