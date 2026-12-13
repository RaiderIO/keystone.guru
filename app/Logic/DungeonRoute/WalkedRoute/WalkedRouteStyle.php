<?php

namespace App\Logic\DungeonRoute\WalkedRoute;

/**
 * How a generated route plays: how far it strays from the way to the next boss, and how much it pulls at once.
 */
enum WalkedRouteStyle: string
{
    case Calm       = 'calm';
    case Standard   = 'standard';
    case Aggressive = 'aggressive';

    /**
     * Yards of detour that cut the chance of picking a pack by a factor e.
     */
    public function getDetourTemperature(): float
    {
        return match ($this) {
            self::Calm       => 30.0,
            self::Standard   => 45.0,
            self::Aggressive => 60.0,
        };
    }

    /**
     * How far another pack may stand from the pull and still be pulled along with it, in yards.
     */
    public function getChainDistance(): float
    {
        return match ($this) {
            self::Calm       => 55.0,
            self::Standard   => 60.0,
            self::Aggressive => 75.0,
        };
    }

    /**
     * What the key level's pull size cap is multiplied by.
     */
    public function getPullCapFactor(): float
    {
        return match ($this) {
            self::Calm       => 0.85,
            self::Standard   => 1.0,
            self::Aggressive => 1.5,
        };
    }
}
