<?php

namespace App\Service\StructuredLogging\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void debugLog()
 * @method void infoLog()
 * @method void noticeLog()
 * @method void warningLog()
 * @method void errorLog()
 * @method void criticalLog()
 * @method void alertLog()
 * @method void emergencyLog()
 */
#[LogEvent('debugLog', Level::Debug)]
#[LogEvent('infoLog', Level::Info)]
#[LogEvent('noticeLog', Level::Notice)]
#[LogEvent('warningLog', Level::Warning)]
#[LogEvent('errorLog', Level::Error)]
#[LogEvent('criticalLog', Level::Critical)]
#[LogEvent('alertLog', Level::Alert)]
#[LogEvent('emergencyLog', Level::Emergency)]
interface StructuredLoggingServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
