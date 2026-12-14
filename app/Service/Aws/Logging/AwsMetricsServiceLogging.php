<?php

namespace App\Service\Aws\Logging;

use App\Logging\StructuredLogging;

class AwsMetricsServiceLogging extends StructuredLogging implements AwsMetricsServiceLoggingInterface
{
    public function getEcsServiceTaskCountsNotConfigured(): void
    {
        $this->info(__METHOD__);
    }

    public function getEcsServiceTaskCountsStart(string $cluster, int $serviceCount): void
    {
        $this->start(__METHOD__, get_defined_vars());
    }

    public function getEcsServiceTaskCountsServiceFailed(string $arn, string $reason): void
    {
        $this->warning(__METHOD__, get_defined_vars());
    }

    public function getEcsServiceTaskCountsFailed(string $errorCode, string $exception): void
    {
        $this->warning(__METHOD__, get_defined_vars());
    }

    public function getEcsServiceTaskCountsEnd(): void
    {
        $this->end(__METHOD__);
    }

    public function getUserUploadsStorageNotConfigured(): void
    {
        $this->info(__METHOD__);
    }

    public function getUserUploadsStorageStart(string $bucketName): void
    {
        $this->start(__METHOD__, get_defined_vars());
    }

    public function getUserUploadsStorageNoDataPoints(): void
    {
        $this->warning(__METHOD__);
    }

    public function getUserUploadsStorageFailed(string $errorCode, string $exception): void
    {
        $this->warning(__METHOD__, get_defined_vars());
    }

    public function getUserUploadsStorageEnd(): void
    {
        $this->end(__METHOD__);
    }
}
