<?php

namespace Tests\Feature\Console\Commands\Scheduler\Telemetry\Measurement;

use App\Console\Commands\Scheduler\Telemetry\Measurement\UploadStorageSize;
use App\Models\Telemetry\TelemetryMetric;
use App\Service\Aws\Logging\AwsMetricsServiceLoggingInterface;
use App\Service\Telemetry\Dtos\TelemetryDataPoint;
use Aws\Api\DateTimeResult;
use Aws\CloudWatch\CloudWatchClient;
use Aws\CloudWatch\Exception\CloudWatchException;
use Aws\Command;
use Aws\Result;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;

#[Group('Console')]
#[Group('Scheduler')]
#[Group('Telemetry')]
final class UploadStorageSizeTest extends PublicTestCase
{
    #[Test]
    public function getDataPoints_givenStorageMetrics_returnsTheLatestSizeAndObjectCount(): void
    {
        // Arrange
        config(['filesystems.disks.s3_user_uploads.bucket' => 'ksg-user-uploads']);
        $requestedMetrics = [];
        $cloudWatchClient = $this->bindCloudWatchClient();
        $cloudWatchClient->shouldReceive('getMetricStatistics')
            ->andReturnUsing(static function (array $arguments) use (&$requestedMetrics): Result {
                $requestedMetrics[$arguments['MetricName']] = $arguments['Dimensions'];
                $latestAverage                              = $arguments['MetricName'] === 'BucketSizeBytes' ? 5000.0 : 42.0;

                return new Result([
                    'Datapoints' => [
                        ['Timestamp' => new DateTimeResult('2026-12-13T00:00:00Z'), 'Average' => $latestAverage],
                        ['Timestamp' => new DateTimeResult('2026-12-12T00:00:00Z'), 'Average' => 1.0],
                    ],
                ]);
            });

        // Act
        $dataPoints = (new UploadStorageSize())->getDataPoints();

        // Assert
        $this->assertEquals(['size_bytes' => 5000.0, 'object_count' => 42.0], self::valuesByName($dataPoints));
        $this->assertEquals([
            'BucketSizeBytes' => [['Name' => 'BucketName', 'Value' => 'ksg-user-uploads'], ['Name' => 'StorageType', 'Value' => 'StandardStorage']],
            'NumberOfObjects' => [['Name' => 'BucketName', 'Value' => 'ksg-user-uploads'], ['Name' => 'StorageType', 'Value' => 'AllStorageTypes']],
        ], $requestedMetrics);
    }

    #[Test]
    public function getDataPoints_givenNoRecentDataPoints_returnsNoDataPoints(): void
    {
        // Arrange
        config(['filesystems.disks.s3_user_uploads.bucket' => 'ksg-user-uploads']);
        $cloudWatchClient = $this->bindCloudWatchClient();
        $cloudWatchClient->shouldReceive('getMetricStatistics')->andReturn(new Result(['Datapoints' => []]));
        $events = LoggingFixtures::recordEvents($this->bindLogging());

        // Act
        $dataPoints = (new UploadStorageSize())->getDataPoints();

        // Assert
        $this->assertSame(1, $events->count('getUserUploadsStorageNoDataPoints'));
        $this->assertSame([], $dataPoints);
    }

    #[Test]
    public function getDataPoints_givenAccessDenied_returnsNoDataPointsAndLogsTheErrorCode(): void
    {
        // Arrange
        config(['filesystems.disks.s3_user_uploads.bucket' => 'ksg-user-uploads']);
        $cloudWatchClient = $this->bindCloudWatchClient();
        $cloudWatchClient->shouldReceive('getMetricStatistics')
            ->once()
            ->andThrow(new CloudWatchException(
                'User is not authorized to perform: cloudwatch:GetMetricStatistics',
                new Command('GetMetricStatistics'),
                ['code' => 'AccessDenied'],
            ));
        $events = LoggingFixtures::recordEvents($this->bindLogging());

        // Act
        $dataPoints = (new UploadStorageSize())->getDataPoints();

        // Assert
        $this->assertSame(1, $events->count('getUserUploadsStorageFailed'));
        $this->assertSame('AccessDenied', $events->context('getUserUploadsStorageFailed')['errorCode']);
        $this->assertStringContainsString('not authorized', $events->context('getUserUploadsStorageFailed')['exception']);
        $this->assertSame([], $dataPoints);
    }

    #[Test]
    public function getDataPoints_givenNoBucketConfigured_returnsNoDataPointsWithoutCallingAws(): void
    {
        // Arrange
        config(['filesystems.disks.s3_user_uploads.bucket' => null]);
        $cloudWatchClient = $this->bindCloudWatchClient();
        $cloudWatchClient->shouldNotReceive('getMetricStatistics');
        $events = LoggingFixtures::recordEvents($this->bindLogging());

        // Act
        $dataPoints = (new UploadStorageSize())->getDataPoints();

        // Assert
        $this->assertSame(1, $events->count('getUserUploadsStorageNotConfigured'));
        $this->assertSame([], $dataPoints);
    }

    private function bindCloudWatchClient(): MockInterface&CloudWatchClient
    {
        /** @var MockInterface&CloudWatchClient $cloudWatchClient */
        $cloudWatchClient = Mockery::mock(CloudWatchClient::class);
        app()->instance(CloudWatchClient::class, $cloudWatchClient);

        return $cloudWatchClient;
    }

    private function bindLogging(): Stub&AwsMetricsServiceLoggingInterface
    {
        $log = $this->createStubPublic(AwsMetricsServiceLoggingInterface::class);
        app()->instance(AwsMetricsServiceLoggingInterface::class, $log);

        return $log;
    }

    /**
     * @param  TelemetryDataPoint[] $dataPoints
     * @return array<string, float>
     */
    private static function valuesByName(array $dataPoints): array
    {
        $result = [];
        foreach ($dataPoints as $dataPoint) {
            self::assertSame(TelemetryMetric::MEASUREMENT_UPLOAD_STORAGE, $dataPoint->measurement);
            $result[$dataPoint->name] = $dataPoint->value;
        }

        return $result;
    }
}
