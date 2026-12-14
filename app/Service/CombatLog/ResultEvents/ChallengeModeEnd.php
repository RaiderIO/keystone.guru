<?php

namespace App\Service\CombatLog\ResultEvents;

use App\Models\Dungeon;
use App\Service\CombatLog\Exceptions\DungeonNotSupportedException;
use Exception;
use Wotuu\WowCombatLog\SpecialEvents\ChallengeModeEnd as ChallengeModeEndEvent;
use Wotuu\WowCombatLog\SpecialEvents\ChallengeModeStart as ChallengeModeStartEvent;

class ChallengeModeEnd extends BaseResultEvent
{
    private Dungeon $dungeon;

    public function __construct(ChallengeModeStartEvent $combatantInfoEvent, ChallengeModeEndEvent $challengeModeEnd)
    {
        parent::__construct($challengeModeEnd);

        try {
            $this->dungeon = Dungeon::where('challenge_mode_id', $combatantInfoEvent->getChallengeModeID())->firstOrFail();
        } catch (Exception) {
            throw new DungeonNotSupportedException(
                sprintf('Dungeon with challenge mode ID %d not found', $combatantInfoEvent->getChallengeModeID()),
            );
        }
    }

    public function getChallengeModeEndEvent(): ChallengeModeEndEvent
    {
        /** @var ChallengeModeEndEvent $baseEvent */
        $baseEvent = $this->getBaseEvent();

        return $baseEvent;
    }

    public function getDungeon(): Dungeon
    {
        return $this->dungeon;
    }
}
