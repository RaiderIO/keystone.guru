<?php

namespace App\Service\Spell\Description\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void calibrateStart(int $spellCount)
 * @method void calibrateEnd()
 * @method void calibrateUnmeasured(int $spellId, string $outcome)
 * @method void calibrateRefused(string $message)
 */
#[LogEvent('calibrateStart')]
#[LogEvent('calibrateEnd')]
#[LogEvent('calibrateUnmeasured', Level::Debug)]
#[LogEvent('calibrateRefused', Level::Error)]
interface SpellDamageCalibrationServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
