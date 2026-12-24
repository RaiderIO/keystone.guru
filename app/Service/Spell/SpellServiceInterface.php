<?php

namespace App\Service\Spell;

interface SpellServiceInterface
{
    /**
     * @return array<int, int>
     */
    public function getMissingSpellIds(): array;
}
