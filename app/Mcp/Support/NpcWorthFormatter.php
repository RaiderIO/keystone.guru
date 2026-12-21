<?php

namespace App\Mcp\Support;

use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Service\Npc\NpcWorthScoreServiceInterface;

/**
 * Formats the NPC worth scores of a dungeon for MCP tool output: per NPC, one entry per key level bracket with enough
 * runs, with unset fields left out.
 */
class NpcWorthFormatter
{
    public const string DESCRIPTION = <<<'TEXT'
        An NPC's worth, where present, lists per key level bracket that real runs gave enough data for: key_level_min,
        key_level_max (absent means and up), run_count, score, kill_rate (share of runs that killed it) and, for a
        boss, wipe_rate. The score says how worthwhile the NPC is to pull for its enemy forces: higher is better, 0 is
        the dungeon's median NPC and below 0 is worse, weighing damage needed per enemy force, how well it groups for
        AoE, the damage it deals and what it costs in interrupts and deaths. Prefer packs of high-scoring NPCs, reading
        the bracket of the route's key level.
        TEXT;

    public function __construct(
        private readonly NpcWorthScoreServiceInterface $npcWorthScoreService,
    ) {
    }

    /**
     * @return array<int, list<array<string, int|float>>> npc id => worth per key level bracket
     */
    public function formatForMappingVersion(Dungeon $dungeon, MappingVersion $mappingVersion): array
    {
        $result = [];
        foreach ($this->npcWorthScoreService->getMapContextScores($dungeon, $mappingVersion) as $npcId => $brackets) {
            $result[(int)$npcId] = array_values(array_map(
                static fn(array $bracket) => array_filter($bracket, static fn($value) => $value !== null),
                $brackets,
            ));
        }

        return $result;
    }
}
