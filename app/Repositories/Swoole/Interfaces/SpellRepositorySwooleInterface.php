<?php

namespace App\Repositories\Swoole\Interfaces;

use App\Repositories\Interfaces\SpellRepositoryInterface;
use Illuminate\Support\Collection;

interface SpellRepositorySwooleInterface extends SpellRepositoryInterface
{
    /**
     * Re-reads the given spells, with their dungeons, into the full catalog when it is built, so this process's own
     * writes keep the catalog matching the database instead of forcing a rebuild.
     *
     * @param Collection<int, int> $spellIds
     */
    public function refreshCatalogSpells(Collection $spellIds): void;
}
