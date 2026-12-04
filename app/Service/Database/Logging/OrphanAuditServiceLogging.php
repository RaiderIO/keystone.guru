<?php

namespace App\Service\Database\Logging;

use App\Logging\StructuredLogging;

class OrphanAuditServiceLogging extends StructuredLogging implements OrphanAuditServiceLoggingInterface
{
    public function discoverRelationsInvokeFailed(string $modelClass, string $method, string $message): void
    {
        $this->debug(__METHOD__, get_defined_vars());
    }

    public function auditRelationStart(string $relationKey, int $timeoutSeconds): void
    {
        $this->start(__METHOD__, get_defined_vars());
    }

    public function auditRelationTimedOut(string $relationKey): void
    {
        $this->warning(__METHOD__, get_defined_vars());
    }

    public function auditRelationFailed(string $relationKey, string $message): void
    {
        $this->warning(__METHOD__, get_defined_vars());
    }

    public function auditRelationEnd(string $status, ?int $orphanCount, int $durationMs): void
    {
        $this->end(__METHOD__, get_defined_vars());
    }
}
