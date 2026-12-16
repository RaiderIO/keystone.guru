<?php

namespace App\Service\CombatLog\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void addSuppressed(string $subjectType, int $subjectId, string $fact, int $factDays, int $subjectDays)
 * @method void removalSuppressed(string $subjectType, int $subjectId, string $fact, int $factDays, int $subjectDays, int $recentSubjectDays)
 */
#[LogEvent('addSuppressed', Level::Debug)]
#[LogEvent('removalSuppressed', Level::Debug)]
interface CombatLogActivityEventServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
