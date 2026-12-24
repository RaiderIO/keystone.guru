<?php

namespace App\Service\Spell;

use App\Repositories\Interfaces\SpellRepositoryInterface;

class SpellService implements SpellServiceInterface
{
    public function __construct(
        private readonly SpellRepositoryInterface $spellRepository,
    ) {
    }

    /**
     * @return int[]
     */
    public function getMissingSpellIds(): array
    {
        return $this->spellRepository->getMissingSpellIds();
    }
}
