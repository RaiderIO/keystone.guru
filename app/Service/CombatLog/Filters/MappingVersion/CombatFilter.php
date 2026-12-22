<?php

namespace App\Service\CombatLog\Filters\MappingVersion;

use App\Service\CombatLog\Filters\BaseCombatFilter;
use App\Service\CombatLog\Filters\Logging\MappingVersionCombatFilterLoggingInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Override;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\SpecialEvents\ZoneChange;

class CombatFilter extends BaseCombatFilter
{
    private bool $zoneFound = false;

    private readonly MappingVersionCombatFilterLoggingInterface $log;

    public function __construct(Collection $resultEvents)
    {
        parent::__construct($resultEvents);

        /** @var MappingVersionCombatFilterLoggingInterface $log */
        $log       = App::make(MappingVersionCombatFilterLoggingInterface::class);
        $this->log = $log;
    }

    #[Override]
    public function parse(BaseEvent $combatLogEvent, int $lineNr): bool
    {
        // First, we wait for the dungeon to start
        if ($combatLogEvent instanceof ZoneChange) {
            $this->log->parseZoneChangeFound(lineNr: $lineNr);
            $this->zoneFound = true;

            return false;
        }

        // If it hasn't started yet, we don't process anything
        if (!$this->zoneFound) {
            return false;
        }

        return parent::parse($combatLogEvent, $lineNr);
    }
}
