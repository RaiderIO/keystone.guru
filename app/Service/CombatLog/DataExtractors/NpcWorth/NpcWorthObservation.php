<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

/**
 * What one run of a combat log file observed of one NPC, before the file's identity (run key, path), the affix group
 * and the timestamps are added.
 */
final readonly class NpcWorthObservation
{
    /**
     * @param list<int>|null                 $affixIds
     * @param int|float                      $damageTaken       a whole number; the schema's integer admits one written as
     *                                                          a float, which toArray() writes back as it came
     * @param int|float                      $killedDamageTaken as $damageTaken
     * @param array<int, array<string, int>> $spells            spell id => its counts, see {@see SpellCounts}
     */
    public function __construct(
        public ?array    $affixIds,
        public int       $damageDone,
        public int|float $damageTaken,
        public int       $dungeonId,
        public int       $engagedMs,
        public ?int      $keyLevel,
        public int|float $killedDamageTaken,
        public int       $killedMaxHp,
        public int       $maxHp,
        public int       $npcId,
        public int       $playerDeaths,
        public int       $runIndex,
        public array     $spells,
        public int       $unitsEngaged,
        public int       $unitsKilled,
        public int       $unitsSeen,
        public int       $unitsSummoned,
    ) {
    }

    /**
     * @param array<string, mixed> $row as the FactSet schema validated it
     */
    public static function fromArray(array $row): self
    {
        return new self(
            $row['affix_ids'],
            $row['damage_done'],
            $row['damage_taken'],
            $row['dungeon_id'],
            $row['engaged_ms'],
            $row['key_level'],
            $row['killed_damage_taken'],
            $row['killed_max_hp'],
            $row['max_hp'],
            $row['npc_id'],
            $row['player_deaths'],
            $row['run_index'],
            $row['spells'],
            $row['units_engaged'],
            $row['units_killed'],
            $row['units_seen'],
            $row['units_summoned'],
        );
    }

    /**
     * @return array<string, mixed> in key order, `spells` an object in key order
     */
    public function toArray(): array
    {
        return [
            'affix_ids'           => $this->affixIds,
            'damage_done'         => $this->damageDone,
            'damage_taken'        => $this->damageTaken,
            'dungeon_id'          => $this->dungeonId,
            'engaged_ms'          => $this->engagedMs,
            'key_level'           => $this->keyLevel,
            'killed_damage_taken' => $this->killedDamageTaken,
            'killed_max_hp'       => $this->killedMaxHp,
            'max_hp'              => $this->maxHp,
            'npc_id'              => $this->npcId,
            'player_deaths'       => $this->playerDeaths,
            'run_index'           => $this->runIndex,
            'spells'              => NpcWorthFacts::canonicalMap($this->spells),
            'units_engaged'       => $this->unitsEngaged,
            'units_killed'        => $this->unitsKilled,
            'units_seen'          => $this->unitsSeen,
            'units_summoned'      => $this->unitsSummoned,
        ];
    }
}
