<?php

namespace App\Service\CombatLog\FactSet;

use App\Models\CombatLog\SpellProperty;
use App\Service\CombatLog\DataExtractors\ImmunityBypasses\ImmunityDefinitions;
use App\Service\CombatLog\DataExtractors\WalkGraph\WalkGraphSettings;
use JsonException;
use UnexpectedValueException;

/**
 * The reference data the facts need besides the combat log, as plain data, so the PHP and the Rust extraction read
 * the same: which dungeon a challenge mode or zone is (per PROJECT_ID where dungeons share the id), which NPCs an encounter defeats, the spell and health lists of
 * {@see \App\Models\Spell\KnownSpell} and {@see \App\Service\CombatLog\Filters\UnitDefeatedFilter}, the ui maps
 * of each dungeon's floors, the walk graph settings and the NPCs summoned without a SUMMON event.
 *
 * The immunity definitions are required: a reference without them is not one the facts can be read with. Its
 * shape is `rust/ingest/schema/reference.schema.json`, which {@see fromJson()} validates against.
 *
 * @phpstan-import-type ImmunityDefinitionRow from ImmunityDefinitions
 *
 * @phpstan-type ReferenceArray array{
 *     blocked_spell_ids: list<int>,
 *     charm_spell_ids: list<int>,
 *     defeated_percentages: array<int|string, float|int>,
 *     dungeon_ids_by_challenge_mode_id: array<int|string, int>,
 *     dungeon_ids_by_map_id: array<int|string, int>,
 *     encounter_npc_ids: array<int|string, list<int>>,
 *     immunity_definitions: list<ImmunityDefinitionRow>,
 *     project_dungeon_ids_by_challenge_mode_id: array<int|string, array<int|string, int>>,
 *     project_dungeon_ids_by_map_id: array<int|string, array<int|string, int>>,
 *     summoned_npc_ids: list<int>,
 *     ui_map_id_mapping: array<int|string, int>,
 *     ui_map_ids_by_dungeon_id: array<int|string, list<int>>,
 *     walk_graph: array{cell_size: float|int, max_speed: float|int, max_step_distance: float|int, max_step_seconds: float|int},
 * }
 */
final readonly class FactSetReference
{
    /**
     * @param array<int, int>             $dungeonIdsByChallengeModeId        the dungeon of a log of an unknown project
     * @param array<int, int>             $dungeonIdsByMapId                  the dungeon of a log of an unknown project
     * @param array<int, array<int, int>> $projectDungeonIdsByChallengeModeId project id => challenge mode id => dungeon id,
     *                                                                        for the ids several dungeons share
     * @param array<int, array<int, int>> $projectDungeonIdsByMapId           project id => map id => dungeon id, for the
     *                                                                        ids several dungeons share
     * @param array<int, list<int>>       $encounterNpcIds                    encounter id => NPC ids, ascending
     * @param list<int>                   $blockedSpellIds                    spells whose casts are left out
     * @param list<int>                   $charmSpellIds                      spells whose aura defeats the unit it lands on
     * @param array<int, float>           $defeatedPercentages                NPC id => the health share at which it is defeated
     * @param array<int, list<int>>       $uiMapIdsByDungeonId                dungeon id => the ui map ids of its floors, ascending
     * @param array<int, int>             $uiMapIdMapping                     ui map id => the ui map id its floor stores
     * @param list<int>                   $summonedNpcIds                     NPCs that are summoned without a SUMMON event
     * @param list<ImmunityDefinitionRow> $immunityDefinitions                the immunities whose bypasses are detected
     */
    public function __construct(
        public array             $dungeonIdsByChallengeModeId,
        public array             $dungeonIdsByMapId,
        public array             $projectDungeonIdsByChallengeModeId,
        public array             $projectDungeonIdsByMapId,
        public array             $encounterNpcIds,
        public array             $blockedSpellIds,
        public array             $charmSpellIds,
        public array             $defeatedPercentages,
        public array             $uiMapIdsByDungeonId,
        public array             $uiMapIdMapping,
        public WalkGraphSettings $walkGraphSettings,
        public array             $summonedNpcIds,
        public array             $immunityDefinitions = [],
    ) {
    }

    /**
     * @throws JsonException
     * @throws UnexpectedValueException when it does not match the reference schema, or an immunity definition's
     *                                  property is not an immunity bypass
     */
    public static function fromJson(string $json): self
    {
        FactSetSchema::validate($json, FactSetSchema::REFERENCE);

        /** @var ReferenceArray $data */
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        $intMap = static function (array $map): array {
            $result = [];
            foreach ($map as $key => $value) {
                $result[(int)$key] = $value;
            }

            return $result;
        };

        return new self(
            array_map(intval(...), $intMap($data['dungeon_ids_by_challenge_mode_id'])),
            array_map(intval(...), $intMap($data['dungeon_ids_by_map_id'])),
            array_map(static fn(array $map) => array_map(intval(...), $intMap($map)), $intMap($data['project_dungeon_ids_by_challenge_mode_id'])),
            array_map(static fn(array $map) => array_map(intval(...), $intMap($map)), $intMap($data['project_dungeon_ids_by_map_id'])),
            array_map(static fn(array $npcIds) => array_values(array_map(intval(...), $npcIds)), $intMap($data['encounter_npc_ids'])),
            $data['blocked_spell_ids'],
            $data['charm_spell_ids'],
            array_map(floatval(...), $intMap($data['defeated_percentages'])),
            array_map(static fn(array $uiMapIds) => array_values(array_map(intval(...), $uiMapIds)), $intMap($data['ui_map_ids_by_dungeon_id'])),
            array_map(intval(...), $intMap($data['ui_map_id_mapping'])),
            new WalkGraphSettings(
                (float)$data['walk_graph']['cell_size'],
                (float)$data['walk_graph']['max_step_seconds'],
                (float)$data['walk_graph']['max_step_distance'],
                (float)$data['walk_graph']['max_speed'],
            ),
            $data['summoned_npc_ids'],
            self::immunityDefinitionsFromArray($data['immunity_definitions']),
        );
    }

    /**
     * @throws JsonException
     */
    public function toJson(): string
    {
        $object = static function (array $map): object {
            ksort($map, SORT_STRING);

            return (object)$map;
        };

        return json_encode([
            'blocked_spell_ids'                        => $this->sortedList($this->blockedSpellIds),
            'charm_spell_ids'                          => $this->sortedList($this->charmSpellIds),
            'defeated_percentages'                     => $object($this->defeatedPercentages),
            'dungeon_ids_by_challenge_mode_id'         => $object($this->dungeonIdsByChallengeModeId),
            'dungeon_ids_by_map_id'                    => $object($this->dungeonIdsByMapId),
            'encounter_npc_ids'                        => $object($this->encounterNpcIds),
            'immunity_definitions'                     => $this->immunityDefinitions,
            'project_dungeon_ids_by_challenge_mode_id' => $object(array_map($object, $this->projectDungeonIdsByChallengeModeId)),
            'project_dungeon_ids_by_map_id'            => $object(array_map($object, $this->projectDungeonIdsByMapId)),
            'summoned_npc_ids'                         => $this->sortedList($this->summonedNpcIds),
            'ui_map_id_mapping'                        => $object($this->uiMapIdMapping),
            'ui_map_ids_by_dungeon_id'                 => $object($this->uiMapIdsByDungeonId),
            'walk_graph'                               => [
                'cell_size'         => $this->walkGraphSettings->cellSize,
                'max_speed'         => $this->walkGraphSettings->maxSpeed,
                'max_step_distance' => $this->walkGraphSettings->maxStepDistance,
                'max_step_seconds'  => $this->walkGraphSettings->maxStepSeconds,
            ],
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION) . "\n";
    }

    /**
     * The dungeon a challenge mode is in a log of the project, the way
     * {@see \App\Service\CombatLog\CombatLogGameVersionResolver::findDungeon()} picks it.
     */
    public function dungeonIdByChallengeModeId(int $challengeModeId, ?int $projectId): ?int
    {
        if ($projectId !== null && isset($this->projectDungeonIdsByChallengeModeId[$projectId][$challengeModeId])) {
            return $this->projectDungeonIdsByChallengeModeId[$projectId][$challengeModeId];
        }

        return $this->dungeonIdsByChallengeModeId[$challengeModeId] ?? null;
    }

    /**
     * The dungeon a zone is in a log of the project, the way
     * {@see \App\Service\CombatLog\CombatLogGameVersionResolver::findDungeon()} picks it.
     */
    public function dungeonIdByMapId(int $mapId, ?int $projectId): ?int
    {
        if ($projectId !== null && isset($this->projectDungeonIdsByMapId[$projectId][$mapId])) {
            return $this->projectDungeonIdsByMapId[$projectId][$mapId];
        }

        return $this->dungeonIdsByMapId[$mapId] ?? null;
    }

    /**
     * @return array<int, true> the ui map ids of the dungeon's floors
     */
    public function dungeonUiMapIds(int $dungeonId): array
    {
        return array_fill_keys($this->uiMapIdsByDungeonId[$dungeonId] ?? [], true);
    }

    /**
     * @param  list<ImmunityDefinitionRow> $rows
     * @return list<ImmunityDefinitionRow>
     *
     * @throws UnexpectedValueException when a definition's property is not an immunity bypass
     */
    private static function immunityDefinitionsFromArray(array $rows): array
    {
        $definitions = [];
        foreach ($rows as $index => $row) {
            if (SpellProperty::tryFrom($row['property'])?->isImmunityBypass() !== true) {
                throw new UnexpectedValueException(sprintf('Immunity definition %d is malformed', $index));
            }

            $definitions[] = [
                'blocks_damage'          => $row['blocks_damage'],
                'blocks_harmful_auras'   => $row['blocks_harmful_auras'],
                'buff_spell_ids'         => $row['buff_spell_ids'],
                'max_duration_ms'        => $row['max_duration_ms'],
                'property'               => $row['property'],
                'protected_schools_mask' => $row['protected_schools_mask'],
            ];
        }

        return $definitions;
    }

    /**
     * @param  list<int> $ids
     * @return list<int>
     */
    private function sortedList(array $ids): array
    {
        sort($ids);

        return $ids;
    }
}
