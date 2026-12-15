<?php

namespace App\Service\Spell\Description\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void calibrateStart(int $spellCount)
 * @method void calibrateEnd()
 * @method void calibrateDisagreed(int $spellId, array<int, float> $candidates)
 * @method void calibrateMisaligned(int $spellId, float $ours, float $theirs)
 */
#[LogEvent('calibrateStart')]
#[LogEvent('calibrateEnd')]
#[LogEvent('calibrateDisagreed', Level::Debug)]
#[LogEvent('calibrateMisaligned', Level::Debug)]
interface SpellDamageCalibrationServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
