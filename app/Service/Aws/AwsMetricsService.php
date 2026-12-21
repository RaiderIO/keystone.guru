<?php

namespace App\Service\Aws;

use App\Service\Aws\Dtos\EcsServiceTaskCount;
use App\Service\Aws\Dtos\S3BucketStorage;
use App\Service\Aws\Logging\AwsMetricsServiceLoggingInterface;
use Aws\CloudWatch\CloudWatchClient;
use Aws\Ecs\EcsClient;
use Aws\Exception\AwsException;
use Illuminate\Support\Carbon;
use Throwable;

class AwsMetricsService implements AwsMetricsServiceInterface
{
    /** ECS DescribeServices accepts at most 10 services per call. */
    private const int DESCRIBE_SERVICES_BATCH_SIZE = 10;

    /** S3 publishes its storage metrics once a day; a few days back still finds the latest one when a day is late. */
    private const int STORAGE_METRICS_LOOKBACK_DAYS = 3;

    private const int STORAGE_METRICS_PERIOD_SECONDS = 86400;

    public function __construct(
        private readonly EcsClient                         $ecsClient,
        private readonly CloudWatchClient                  $cloudWatchClient,
        private readonly AwsMetricsServiceLoggingInterface $log,
    ) {
    }

    public function getEcsServiceTaskCounts(): array
    {
        $cluster      = (string)config('keystoneguru.telemetry.aws.ecs_cluster');
        $serviceNames = array_values(array_filter(
            array_map(trim(...), explode(',', (string)config('keystoneguru.telemetry.aws.ecs_services'))),
            static fn(string $serviceName) => $serviceName !== '',
        ));

        if ($cluster === '' || $serviceNames === []) {
            $this->log->getEcsServiceTaskCountsNotConfigured();

            return [];
        }

        $this->log->getEcsServiceTaskCountsStart(cluster: $cluster, serviceCount: count($serviceNames));

        try {
            $result = [];
            foreach (array_chunk($serviceNames, self::DESCRIBE_SERVICES_BATCH_SIZE) as $serviceNamesBatch) {
                $response = $this->ecsClient->describeServices([
                    'cluster'  => $cluster,
                    'services' => $serviceNamesBatch,
                ]);

                foreach ($response['services'] ?? [] as $service) {
                    $result[] = new EcsServiceTaskCount(
                        $service['serviceName'],
                        (int)$service['runningCount'],
                        (int)$service['desiredCount'],
                    );
                }

                foreach ($response['failures'] ?? [] as $failure) {
                    $this->log->getEcsServiceTaskCountsServiceFailed(arn: $failure['arn'] ?? '', reason: $failure['reason'] ?? '');
                }
            }

            return $result;
        } catch (Throwable $exception) {
            $this->log->getEcsServiceTaskCountsFailed(errorCode: self::getErrorCode($exception), exception: $exception->getMessage());

            return [];
        } finally {
            $this->log->getEcsServiceTaskCountsEnd();
        }
    }

    public function getUserUploadsStorage(): ?S3BucketStorage
    {
        $bucketName = (string)config('filesystems.disks.s3_user_uploads.bucket');

        if ($bucketName === '') {
            $this->log->getUserUploadsStorageNotConfigured();

            return null;
        }

        $this->log->getUserUploadsStorageStart(bucketName: $bucketName);

        try {
            $storage = new S3BucketStorage(
                $bucketName,
                $this->getLatestDailyStorageMetric($bucketName, 'BucketSizeBytes', 'StandardStorage'),
                $this->getLatestDailyStorageMetric($bucketName, 'NumberOfObjects', 'AllStorageTypes'),
            );

            if ($storage->sizeBytes === null && $storage->objectCount === null) {
                $this->log->getUserUploadsStorageNoDataPoints();

                return null;
            }

            return $storage;
        } catch (Throwable $exception) {
            $this->log->getUserUploadsStorageFailed(errorCode: self::getErrorCode($exception), exception: $exception->getMessage());

            return null;
        } finally {
            $this->log->getUserUploadsStorageEnd();
        }
    }

    private function getLatestDailyStorageMetric(string $bucketName, string $metricName, string $storageType): ?float
    {
        $response = $this->cloudWatchClient->getMetricStatistics([
            'Namespace'  => 'AWS/S3',
            'MetricName' => $metricName,
            'Dimensions' => [
                ['Name' => 'BucketName', 'Value' => $bucketName],
                ['Name' => 'StorageType', 'Value' => $storageType],
            ],
            'StartTime'  => now()->subDays(self::STORAGE_METRICS_LOOKBACK_DAYS)->getTimestamp(),
            'EndTime'    => now()->getTimestamp(),
            'Period'     => self::STORAGE_METRICS_PERIOD_SECONDS,
            'Statistics' => ['Average'],
        ]);

        /** @var array<int, array{Timestamp: mixed, Average: float}> $dataPoints */
        $dataPoints = $response['Datapoints'] ?? [];

        $latestDataPoint = collect($dataPoints)
            ->sortByDesc(static fn(array $dataPoint) => Carbon::make($dataPoint['Timestamp'])?->getTimestamp())
            ->first();

        return $latestDataPoint === null ? null : (float)$latestDataPoint['Average'];
    }

    private static function getErrorCode(Throwable $exception): string
    {
        if ($exception instanceof AwsException) {
            return $exception->getAwsErrorCode() ?? $exception::class;
        }

        return $exception::class;
    }
}
