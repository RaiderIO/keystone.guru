<?php

namespace App\Service\Compendium;

use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use App\Models\Spell\Spell;
use Illuminate\Support\Collection;

interface SpellCompendiumServiceInterface
{
    /**
     * Build the merged, sorted event feed for the Spell compendium detail page.
     * Combines CombatLogSpellEvents and CombatLogNpcEvents (SpellAssigned), sorted by created_at descending.
     *
     * @param  GameVersion|null                                       $gameVersion Only events of logs of this game version; null for every game version.
     * @param  Collection<int, Npc>|null                              $loadedNpcs  NPCs the caller already loaded with their tooltip relations; the rest is queried.
     * @return Collection<int, CombatLogNpcEvent|CombatLogSpellEvent>
     */
    public function buildEventFeed(Spell $spell, ?GameVersion $gameVersion = null, ?Collection $loadedNpcs = null): Collection;
}
