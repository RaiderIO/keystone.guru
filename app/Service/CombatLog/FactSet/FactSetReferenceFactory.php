<?php

namespace App\Service\CombatLog\FactSet;

use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\Npc\Npc;
use App\Models\Spell\KnownSpell;
use App\Service\CombatLog\DataExtractors\WalkGraph\WalkGraphSettings;
use App\Service\CombatLog\Filters\UnitDefeatedFilter;

/**
 * The reference data of the facts as the database and the code have it now.
 */
class FactSetReferenceFactory
{
    public function create(): FactSetReference
    {
        $dungeonIdsByChallengeModeId = [];
        $dungeonIdsByMapId           = [];
        foreach (Dungeon::query()->orderBy('id')->get(['id', 'challenge_mode_id', 'map_id']) as $dungeon) {
            if ($dungeon->challenge_mode_id !== null) {
                $dungeonIdsByChallengeModeId[(int)$dungeon->challenge_mode_id] ??= $dungeon->id;
            }

            if ($dungeon->map_id !== null) {
                $dungeonIdsByMapId[(int)$dungeon->map_id] ??= $dungeon->id;
            }
        }

        $encounterNpcIds = [];
        foreach (Npc::query()->whereNotNull('encounter_id')->orderBy('id')->pluck('encounter_id', 'id') as $npcId => $encounterId) {
            $encounterNpcIds[(int)$encounterId][] = (int)$npcId;
        }

        $uiMapIdsByDungeonId = [];
        foreach (Floor::query()->whereNotNull('ui_map_id')->orderBy('dungeon_id')->orderBy('ui_map_id')->get(['dungeon_id', 'ui_map_id']) as $floor) {
            $uiMapIdsByDungeonId[$floor->dungeon_id][(int)$floor->ui_map_id] = (int)$floor->ui_map_id;
        }

        return new FactSetReference(
            $dungeonIdsByChallengeModeId,
            $dungeonIdsByMapId,
            $encounterNpcIds,
            KnownSpell::combatLogBlockedSpellIds(),
            KnownSpell::CHARM_SPELLS,
            UnitDefeatedFilter::DEFEATED_PERCENTAGE,
            array_map(array_values(...), $uiMapIdsByDungeonId),
            Floor::UI_MAP_ID_MAPPING,
            WalkGraphSettings::fromConfig(),
        );
    }
}
