<?php

namespace App\Service\UserCharacter\Enums;

/**
 * What came of reading the best runs of one character.
 */
enum BestRunsOutcome: string
{
    /** Has a timed run we could store, whether or not it was higher than the stored one. */
    case WithRuns = 'withRuns';

    case WithoutRuns = 'withoutRuns';

    /** Raider.IO does not know the character, or its profile is private there. */
    case NotFound = 'notFound';

    /** Raider.IO has a character of another class under this name. */
    case OtherClass = 'otherClass';

    /** The request failed; it can work the next day. */
    case Failed = 'failed';

    /** There was an answer or there were runs, but nothing we can use. */
    case Unusable = 'unusable';

    /** Not asked for, as the feature is off for the user. */
    case Skipped = 'skipped';
}
