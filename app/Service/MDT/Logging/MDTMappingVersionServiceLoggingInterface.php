<?php

namespace App\Service\MDT\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void getFloorAccuracyNoCloneFound(int $mdtNpcId, int $cloneIndex)
 */
#[LogEvent('getFloorAccuracyNoCloneFound', Level::Warning)]
interface MDTMappingVersionServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
