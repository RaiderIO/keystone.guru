<?php

namespace App\Service\CombatLog\ResultEvents;

use Wotuu\WowCombatLog\CombatEvents\AdvancedCombatLogEvent;
use Wotuu\WowCombatLog\Guid\Player;
use Wotuu\WowCombatLog\SpecialEvents\UnitDied;

class PlayerDied extends BaseResultEvent
{
    public function __construct(
        UnitDied                                 $unitDied,
        private readonly Player                  $guid,
        private readonly ?AdvancedCombatLogEvent $lastKnownEvent,
    ) {
        parent::__construct($unitDied);
    }

    public function getGuid(): Player
    {
        return $this->guid;
    }

    public function getLastKnownEvent(): ?AdvancedCombatLogEvent
    {
        return $this->lastKnownEvent;
    }
}
