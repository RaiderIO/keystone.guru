<?php

namespace App\Service\MDT;

interface MDTNpcSpellServiceInterface
{
    /**
     * The ids of every spell MDT lists on an NPC, in any dungeon it has data for.
     *
     * @return array<int, int> Keyed by spell id
     */
    public function getListedSpellIds(): array;
}
