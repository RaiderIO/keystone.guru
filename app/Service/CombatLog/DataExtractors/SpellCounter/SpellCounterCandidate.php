<?php

namespace App\Service\CombatLog\DataExtractors\SpellCounter;

/**
 * One SpellCounter candidate of a combat log file: a {@see RemovalCandidate}, a {@see LaterCounterCandidate} or an
 * {@see AbandonedCastCandidate}.
 */
interface SpellCounterCandidate
{
    /**
     * @return array<string, mixed> in key order, with its `kind`
     */
    public function toArray(): array;
}
