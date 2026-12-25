<?php

namespace App\Service\Spell\Description;

use App\Service\Spell\Description\Dtos\SpellDamageCalibrationResult;
use Closure;

/**
 * Measures what a spell's damage and healing coefficients are multiplied by to become the amounts the
 * game shows.
 *
 * Nothing in the game client's own data derives it: the spell carries no content tuning, and only a
 * handful of creatures carry one of their own. It is measured against the game's rendered numbers
 * instead, once per patch, and shipped in the seeders - never fetched while serving a page.
 */
interface SpellDamageCalibrationServiceInterface
{
    /**
     * Measures the spells without a multiplier, and a few of the spells that share each stored one: a
     * patch moves them together, so when one of those moved, every spell with that multiplier is measured.
     *
     * @param bool                         $force      measure every spell again
     * @param array<int, int>|null         $spellIds   measure only these spells
     * @param Closure(int, int): void|null $onProgress called with the number of spells done and the total so far
     */
    public function calibrate(bool $force = false, ?array $spellIds = null, ?Closure $onProgress = null): SpellDamageCalibrationResult;
}
