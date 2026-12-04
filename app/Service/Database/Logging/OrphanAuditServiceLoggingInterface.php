<?php

namespace App\Service\Database\Logging;

interface OrphanAuditServiceLoggingInterface
{
    public function discoverRelationsInvokeFailed(string $modelClass, string $method, string $message): void;

    public function auditRelationStart(string $relationKey, int $timeoutSeconds): void;

    public function auditRelationTimedOut(string $relationKey): void;

    public function auditRelationFailed(string $relationKey, string $message): void;

    public function auditRelationEnd(string $status, ?int $orphanCount, int $durationMs): void;
}
