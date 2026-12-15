<?php

namespace App\Service\Compendium;

use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use App\Service\Compendium\Dtos\NpcEncounterMechanics;
use App\Service\Npc\Dtos\NpcWorthScore;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

interface NpcCompendiumServiceInterface
{
    /**
     * Build the merged, sorted event feed for the NPC compendium detail page.
     * Combines CombatLogNpcEvents and CombatLogSpellEvents, sorted by created_at descending.
     *
     * @param  GameVersion|null                                       $gameVersion Only events of logs of this game version; null for every game version.
     * @return Collection<int, CombatLogNpcEvent|CombatLogSpellEvent>
     */
    public function buildEventFeed(Npc $npc, ?GameVersion $gameVersion = null): Collection;

    /**
     * The boss mechanics derived from combat logs that the NPC's Compendium page shows: every mechanic of the
     * encounters the NPC is a boss of, and what the NPC itself is in the encounters it is no boss of.
     */
    public function getEncounterMechanics(Npc $npc): NpcEncounterMechanics;

    /**
     * The worth score of the NPC and the combat-log metrics it was built from, per dungeon and key level bracket, for
     * the brackets with at least keystoneguru.combat_log_worth_observations.metrics.min_runs runs, ordered by dungeon
     * and bracket.
     *
     * @return Collection<int, NpcWorthScore>
     */
    public function getWorthScores(Npc $npc): Collection;

    /**
     * Get paginated list of distinct dates that have activity events for the given dungeon, sorted descending.
     *
     * @return LengthAwarePaginator<int, string>
     */
    public function getActivityDates(int $perPage = 10, ?Dungeon $dungeon = null, ?GameVersion $gameVersion = null): LengthAwarePaginator;

    /**
     * Get all events (NPC + Spell) for a specific calendar day and dungeon, sorted by created_at descending.
     *
     * @return Collection<int, CombatLogNpcEvent|CombatLogSpellEvent>
     */
    public function getEventsForDate(Carbon $date, ?Dungeon $dungeon = null, ?GameVersion $gameVersion = null): Collection;

    /**
     * {@see getEventsForDate()} for several days at once, in a single query per event table.
     *
     * @param  Collection<int, string>                                                    $dates `Y-m-d` dates
     * @return Collection<string, Collection<int, CombatLogNpcEvent|CombatLogSpellEvent>> keyed by date, in the order given
     */
    public function getEventsForDates(Collection $dates, ?Dungeon $dungeon = null, ?GameVersion $gameVersion = null): Collection;
}
