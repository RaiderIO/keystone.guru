<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

/**
 * One pull of a run: every unit engaged from the first engagement until all of them died or went idle.
 */
final class Pull
{
    public int $lastMs;

    /** Engaged units of this pull that have not died yet */
    public int $alive = 0;

    /** @var array<int, PullNpcCounts> NPC id => counts */
    public array $npcs = [];

    public int $killedMaxHp = 0;

    public int $playerDeaths = 0;

    public function __construct(
        public readonly int    $dungeonId,
        public readonly ?int   $keyLevel,
        /** @var list<int>|null */
        public readonly ?array $affixIds,
        public ?int            $encounterId,
        public readonly int    $startMs,
    ) {
        $this->lastMs = $startMs;
    }

    public function addUnit(TrackedUnit $unit): void
    {
        $this->alive++;
        $this->npcCounts($unit->npcId)->engaged++;
    }

    public function killUnit(TrackedUnit $unit, int $timestampMs): void
    {
        $this->alive--;
        $this->npcCounts($unit->npcId)->killed++;
        $this->killedMaxHp += $unit->maxHp;
        $this->lastMs = max($this->lastMs, $timestampMs);
    }

    public function getDurationMs(): int
    {
        return $this->lastMs - $this->startMs;
    }

    private function npcCounts(int $npcId): PullNpcCounts
    {
        return $this->npcs[$npcId] ??= new PullNpcCounts();
    }
}
