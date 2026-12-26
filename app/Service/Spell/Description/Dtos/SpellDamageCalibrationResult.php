<?php

namespace App\Service\Spell\Description\Dtos;

class SpellDamageCalibrationResult
{
    /**
     * @param int             $measured   spells that had no multiplier and now have one
     * @param int             $corrected  spells whose stored multiplier was out of date
     * @param int             $unchanged  spells whose stored multiplier still gives the game's numbers
     * @param array<int, int> $unmeasured ids of the spells whose multiplier could not be measured and was left alone
     * @param bool            $refused    Wowhead refused a request, so the run stopped early
     */
    public function __construct(
        public int   $measured = 0,
        public int   $corrected = 0,
        public int   $unchanged = 0,
        public array $unmeasured = [],
        public bool  $refused = false,
    ) {
    }
}
