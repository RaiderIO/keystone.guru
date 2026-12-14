<?php

namespace App\Service\Aws\Logging;

interface AwsMetricsServiceLoggingInterface
{
    public function getEcsServiceTaskCountsNotConfigured(): void;

    public function getEcsServiceTaskCountsStart(string $cluster, int $serviceCount): void;

    public function getEcsServiceTaskCountsServiceFailed(string $arn, string $reason): void;

    public function getEcsServiceTaskCountsFailed(string $errorCode, string $exception): void;

    public function getEcsServiceTaskCountsEnd(): void;

    public function getUserUploadsStorageNotConfigured(): void;

    public function getUserUploadsStorageStart(string $bucketName): void;

    public function getUserUploadsStorageNoDataPoints(): void;

    public function getUserUploadsStorageFailed(string $errorCode, string $exception): void;

    public function getUserUploadsStorageEnd(): void;
}
