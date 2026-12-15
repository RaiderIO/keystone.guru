<?php

namespace App\Service\ChallengeModeRunData\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void convertStart()
 * @method void convertEnd()
 * @method void convertChallengeModeRunDataStart(int $challengeModeRunDataId)
 * @method void convertChallengeModeRunDataNoChallengeModeIdSet()
 * @method void convertChallengeModeRunDataEnd(int $count)
 */
#[LogEvent('convertStart')]
#[LogEvent('convertEnd')]
#[LogEvent('convertChallengeModeRunDataStart')]
#[LogEvent('convertChallengeModeRunDataNoChallengeModeIdSet', Level::Debug)]
#[LogEvent('convertChallengeModeRunDataEnd')]
interface ChallengeModeRunDataServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
