<?php

namespace App\Service\Spell\Description\Dtos;

/**
 * What a comparison of our description with the game's text says about a spell's damage multiplier.
 */
class SpellDamageMeasurement
{
    /**
     * @param float|null                                          $multiplier only when measured
     * @param array<int, array{coefficient: float, shown: float}> $amounts    the coefficients and the amounts the game shows for them
     */
    public function __construct(
        public readonly SpellDamageMeasurementOutcome $outcome,
        public readonly ?float                        $multiplier = null,
        public readonly array                         $amounts = [],
    ) {
    }
}
