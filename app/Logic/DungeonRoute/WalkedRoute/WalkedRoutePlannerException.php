<?php

namespace App\Logic\DungeonRoute\WalkedRoute;

use Exception;

/**
 * Thrown when a dungeon offers nowhere to start a walk, or a walk does not reach its final boss.
 */
class WalkedRoutePlannerException extends Exception
{
}
