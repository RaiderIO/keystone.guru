<?php

namespace App\Service\Npc\Dtos;

use App\Models\Npc\NpcWorthMetric;

/**
 * How worthwhile one NPC is to kill in one dungeon and key level bracket, with the named components the score was
 * built from. Every component is null when the bracket's combat logs could not produce it.
 */
readonly class NpcWorthScore
{
    /**
     * @param float|null $score                   Higher is better value to pull; 0 is the dungeon's median NPC. Null
     *                                            without enough kills or without enemy forces
     * @param float|null $value                   The dungeon's median effective health per enemy force divided by this
     *                                            NPC's: 2 means half the damage per force
     * @param float|null $effectiveHealthPerForce Damage players dealt per killed unit, per enemy force it gives
     * @param float      $aoeFactor               From the pack sizes of the NPC's placements: alone 0.7, a pair 0.85,
     *                                            three or more 1
     * @param float|null $danger                  Damage to players per engaged unit and enemy force, relative to the
     *                                            dungeon's median
     * @param float|null $annoyance               Interrupts, dispels and purges players spent per unit-minute
     * @param float|null $deathsPerRun            Player deaths per run that met the NPC; null below the sample the
     *                                            deaths need
     */
    public function __construct(
        public NpcWorthMetric $metric,
        public ?float         $score,
        public ?float         $value,
        public ?float         $effectiveHealthPerForce,
        public float          $aoeFactor,
        public ?float         $danger,
        public ?float         $annoyance,
        public ?float         $deathsPerRun,
    ) {
    }

    /**
     * The score as shown: one decimal, never negative zero.
     */
    public function getRoundedScore(): ?float
    {
        return $this->score === null ? null : round($this->score, 1) + 0.0;
    }

    /**
     * The rounded score with a sign when positive: "+1.2", "0.0", "-0.8".
     */
    public function getFormattedScore(): ?string
    {
        $roundedScore = $this->getRoundedScore();
        if ($roundedScore === null) {
            return null;
        }

        return sprintf($roundedScore > 0 ? '+%.1f' : '%.1f', $roundedScore);
    }

    /**
     * The compact form the enemy map tooltip reads.
     *
     * @return array{key_level_min: int, key_level_max: int|null, run_count: int, score: float|null, kill_rate: float|null, wipe_rate: float|null}
     */
    public function toMapContextArray(): array
    {
        $killRate = $this->metric->getKillRate();
        $wipeRate = $this->metric->getWipeRate();

        return [
            'key_level_min' => $this->metric->key_level_min,
            'key_level_max' => $this->metric->key_level_max,
            'run_count'     => $this->metric->run_count,
            'score'         => $this->getRoundedScore(),
            'kill_rate'     => $killRate === null ? null : round($killRate, 2),
            'wipe_rate'     => $wipeRate === null ? null : round($wipeRate, 2),
        ];
    }
}
