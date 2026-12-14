<?php

namespace App\Service\CombatLog\ResultEvents;

use Wotuu\WowCombatLog\SpecialEvents\CombatLogVersion as CombatLogVersionEvent;

class CombatLogVersion extends BaseResultEvent
{
    public function __construct(CombatLogVersionEvent $baseEvent)
    {
        parent::__construct($baseEvent);
    }
}
