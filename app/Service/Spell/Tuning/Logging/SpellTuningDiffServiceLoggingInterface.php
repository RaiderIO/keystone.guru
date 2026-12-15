<?php

namespace App\Service\Spell\Tuning\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void diffStart(string $fromBuild, string $toBuild, int $gameVersionId)
 * @method void diffSpellChanged(int $spellId, int $changeCount)
 * @method void diffEnd()
 * @method void storeStart(string $fromBuild, string $toBuild, int $gameVersionId, int $changeCount)
 * @method void storeEnd()
 */
#[LogEvent('diffStart')]
#[LogEvent('diffSpellChanged', Level::Debug)]
#[LogEvent('diffEnd')]
#[LogEvent('storeStart')]
#[LogEvent('storeEnd')]
interface SpellTuningDiffServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
