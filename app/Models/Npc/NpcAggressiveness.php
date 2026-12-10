<?php

namespace App\Models\Npc;

/**
 * How an NPC reacts to players. Backs the npcs.aggressiveness MySQL enum column.
 */
enum NpcAggressiveness: string
{
    case Aggressive = 'aggressive';
    case Unfriendly = 'unfriendly';
    case Neutral    = 'neutral';
    case Friendly   = 'friendly';
    case Awakened   = 'awakened';
}
