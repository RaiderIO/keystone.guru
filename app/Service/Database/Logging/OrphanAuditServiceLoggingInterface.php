<?php

namespace App\Service\Database\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void discoverRelationsInvokeFailed(string $modelClass, string $method, string $message)
 * @method void auditRelationStart(string $relationKey, int $timeoutSeconds)
 * @method void auditRelationTimedOut(string $relationKey)
 * @method void auditRelationFailed(string $relationKey, string $message)
 * @method void auditRelationEnd(string $status, ?int $orphanCount, int $durationMs)
 */
#[LogEvent('discoverRelationsInvokeFailed', Level::Debug)]
#[LogEvent('auditRelationStart')]
#[LogEvent('auditRelationTimedOut', Level::Warning)]
#[LogEvent('auditRelationFailed', Level::Warning)]
#[LogEvent('auditRelationEnd')]
interface OrphanAuditServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
