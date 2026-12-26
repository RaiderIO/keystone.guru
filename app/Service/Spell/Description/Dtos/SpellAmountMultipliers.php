<?php

namespace App\Service\Spell\Description\Dtos;

/**
 * What the damage and healing coefficients of one spell are multiplied by to become the amounts the game shows.
 */
class SpellAmountMultipliers
{
    /**
     * @param float|null $healing only when the spell's healing and absorbs scale differently from its damage
     */
    public function __construct(
        private readonly float  $damage,
        private readonly ?float $healing = null,
    ) {
    }

    public function getForKind(SpellDescriptionValueKind $kind): float
    {
        return $kind === SpellDescriptionValueKind::Healing ? $this->healing ?? $this->damage : $this->damage;
    }
}
