<?php

namespace App\Service\CombatLog\FactSet;

use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\Npc\Npc;
use App\Models\Spell\KnownSpell;
use App\Repositories\Swoole\Interfaces\SpellRepositorySwooleInterface;
use App\Service\CombatLog\CombatLogDataExtractionService;
use App\Service\CombatLog\CombatLogGameVersionResolver;
use App\Service\CombatLog\DataExtractors\SpellCounter\SpellCounterReference;
use App\Service\CombatLog\DataExtractors\WalkGraph\WalkGraphSettings;
use App\Service\CombatLog\Filters\UnitDefeatedFilter;

/**
 * The reference data of the facts as the database and the code have it now.
 */
class FactSetReferenceFactory
{
    private readonly CombatLogGameVersionResolver $gameVersionResolver;

    public function __construct(?CombatLogGameVersionResolver $gameVersionResolver = null)
    {
        $this->gameVersionResolver = $gameVersionResolver ?? app(CombatLogGameVersionResolver::class);
    }

    public function create(): FactSetReference
    {
        $dungeonIdsByChallengeModeId = [];
        $dungeonIdsByMapId           = [];
        /** @var array<int, int> $challengeModeIdCounts */
        $challengeModeIdCounts = [];
        /** @var array<int, int> $mapIdCounts */
        $mapIdCounts = [];
        foreach (Dungeon::query()->orderBy('id')->get(['id', 'challenge_mode_id', 'map_id']) as $dungeon) {
            if ($dungeon->challenge_mode_id !== null) {
                $dungeonIdsByChallengeModeId[(int)$dungeon->challenge_mode_id] ??= $dungeon->id;
                $challengeModeIdCounts[(int)$dungeon->challenge_mode_id] = ($challengeModeIdCounts[(int)$dungeon->challenge_mode_id] ?? 0) + 1;
            }

            if ($dungeon->map_id !== null) {
                $dungeonIdsByMapId[(int)$dungeon->map_id] ??= $dungeon->id;
                $mapIdCounts[(int)$dungeon->map_id] = ($mapIdCounts[(int)$dungeon->map_id] ?? 0) + 1;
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
            $this->projectDungeonIds('challenge_mode_id', $challengeModeIdCounts),
            $this->projectDungeonIds('map_id', $mapIdCounts),
            $encounterNpcIds,
            KnownSpell::combatLogBlockedSpellIds(),
            KnownSpell::CHARM_SPELLS,
            UnitDefeatedFilter::DEFEATED_PERCENTAGE,
            array_map(array_values(...), $uiMapIdsByDungeonId),
            Floor::UI_MAP_ID_MAPPING,
            WalkGraphSettings::fromConfig(),
            CombatLogDataExtractionService::SUMMONED_NPC_IDS,
            SpellCounterReference::fromCatalog(app(SpellRepositorySwooleInterface::class)->getAllKeyedWithSpellDungeons()),
        );
    }

    /**
     * Every known project's dungeon for each id several dungeons share; an id one dungeon has is that dungeon in
     * every project.
     *
     * @param  'challenge_mode_id'|'map_id' $column
     * @param  array<int, int>              $idCounts id => the number of dungeons that have it
     * @return array<int, array<int, int>>  project id => id => dungeon id
     */
    private function projectDungeonIds(string $column, array $idCounts): array
    {
        $result = [];
        foreach ($this->gameVersionResolver->getKnownProjectIds() as $projectId) {
            foreach ($idCounts as $id => $count) {
                if ($count < 2) {
                    continue;
                }

                $dungeon = $this->gameVersionResolver->findDungeon($column, $id, $projectId);
                if ($dungeon !== null) {
                    $result[$projectId][$id] = $dungeon->id;
                }
            }
        }

        return $result;
    }
}
