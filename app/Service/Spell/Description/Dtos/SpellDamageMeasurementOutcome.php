<?php

namespace App\Service\Spell\Description\Dtos;

enum SpellDamageMeasurementOutcome
{
    case Measured;

    /** The game's text shows no damage number that is scaled. */
    case NotScaled;

    /** Our words do not appear in the game's text exactly once, so no number can be matched to ours. */
    case Unmatched;

    /** The words match, but a duration or another fixed number differs, or the damage numbers need different multipliers. */
    case Disagreed;
}
