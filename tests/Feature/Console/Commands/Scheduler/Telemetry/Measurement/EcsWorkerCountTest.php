<?php

namespace Tests\Feature\Console\Commands\Scheduler\Telemetry\Measurement;

use App\Console\Commands\Scheduler\Telemetry\Measurement\EcsWorkerCount;
use App\Models\Telemetry\TelemetryMetric;
use App\Service\Aws\Logging\AwsMetricsServiceLoggingInterface;
use App\Service\Telemetry\Dtos\TelemetryDataPoint;
use Aws\Command;
use Aws\Ecs\EcsClient;
use Aws\Ecs\Exception\EcsException;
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
final class EcsWorkerCountTest extends PublicTestCase
{
    #[Test]
    public function getDataPoints_givenConfiguredServices_returnsRunningAndDesiredCountPerService(): void
    {
        // Arrange
        config([
            'keystoneguru.telemetry.aws.ecs_cluster'  => 'ksg-cluster',
            'keystoneguru.telemetry.aws.ecs_services' => 'production-web, production-cron',
        ]);
        $ecsClient = $this->bindEcsClient();
        $ecsClient->shouldReceive('describeServices')
            ->once()
            ->with(['cluster' => 'ksg-cluster', 'services' => ['production-web', 'production-cron']])
            ->andReturn(new Result([
                'services' => [
                    ['serviceName' => 'production-web', 'runningCount' => 3, 'desiredCount' => 4],
                    ['serviceName' => 'production-cron', 'runningCount' => 1, 'desiredCount' => 1],
                ],
                'failures' => [],
            ]));

        // Act
        $dataPoints = (new EcsWorkerCount())->getDataPoints();

        // Assert
        $this->assertEquals([
            'running_count|production-web'  => 3,
            'desired_count|production-web'  => 4,
            'running_count|production-cron' => 1,
            'desired_count|production-cron' => 1,
        ], self::valuesByNameAndTag($dataPoints));
    }

    #[Test]
    public function getDataPoints_givenMoreThanTenServices_describesThemInBatchesOfTen(): void
    {
        // Arrange
        $serviceNames = array_map(static fn(int $index) => sprintf('production-service-%d', $index), range(1, 11));
        config([
            'keystoneguru.telemetry.aws.ecs_cluster'  => 'ksg-cluster',
            'keystoneguru.telemetry.aws.ecs_services' => implode(',', $serviceNames),
        ]);
        $requestedBatches = [];
        $ecsClient        = $this->bindEcsClient();
        $ecsClient->shouldReceive('describeServices')
            ->andReturnUsing(static function (array $arguments) use (&$requestedBatches): Result {
                $requestedBatches[] = $arguments['services'];

                return new Result([
                    'services' => array_map(
                        static fn(string $serviceName) => ['serviceName' => $serviceName, 'runningCount' => 1, 'desiredCount' => 1],
                        $arguments['services'],
                    ),
                ]);
            });

        // Act
        $dataPoints = (new EcsWorkerCount())->getDataPoints();

        // Assert
        $this->assertSame([array_slice($serviceNames, 0, 10), array_slice($serviceNames, 10)], $requestedBatches);
        $this->assertCount(22, $dataPoints);
    }

    #[Test]
    public function getDataPoints_givenAccessDenied_returnsNoDataPointsAndLogsTheErrorCode(): void
    {
        // Arrange
        config([
            'keystoneguru.telemetry.aws.ecs_cluster'  => 'ksg-cluster',
            'keystoneguru.telemetry.aws.ecs_services' => 'production-web',
        ]);
        $ecsClient = $this->bindEcsClient();
        $ecsClient->shouldReceive('describeServices')
            ->once()
            ->andThrow(new EcsException(
                'User is not authorized to perform: ecs:DescribeServices',
                new Command('DescribeServices'),
                ['code' => 'AccessDeniedException'],
            ));
        $events = LoggingFixtures::recordEvents($this->bindLogging());

        // Act
        $dataPoints = (new EcsWorkerCount())->getDataPoints();

        // Assert
        $this->assertSame(1, $events->count('getEcsServiceTaskCountsFailed'));
        $this->assertSame('AccessDeniedException', $events->context('getEcsServiceTaskCountsFailed')['errorCode']);
        $this->assertStringContainsString('not authorized', $events->context('getEcsServiceTaskCountsFailed')['exception']);
        $this->assertSame([], $dataPoints);
    }

    #[Test]
    public function getDataPoints_givenNoClusterConfigured_returnsNoDataPointsWithoutCallingAws(): void
    {
        // Arrange
        config([
            'keystoneguru.telemetry.aws.ecs_cluster'  => null,
            'keystoneguru.telemetry.aws.ecs_services' => 'production-web',
        ]);
        $ecsClient = $this->bindEcsClient();
        $ecsClient->shouldNotReceive('describeServices');
        $events = LoggingFixtures::recordEvents($this->bindLogging());

        // Act
        $dataPoints = (new EcsWorkerCount())->getDataPoints();

        // Assert
        $this->assertSame(1, $events->count('getEcsServiceTaskCountsNotConfigured'));
        $this->assertSame([], $dataPoints);
    }

    private function bindEcsClient(): MockInterface&EcsClient
    {
        /** @var MockInterface&EcsClient $ecsClient */
        $ecsClient = Mockery::mock(EcsClient::class);
        app()->instance(EcsClient::class, $ecsClient);

        return $ecsClient;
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
    private static function valuesByNameAndTag(array $dataPoints): array
    {
        $result = [];
        foreach ($dataPoints as $dataPoint) {
            self::assertSame(TelemetryMetric::MEASUREMENT_ECS, $dataPoint->measurement);
            $result[sprintf('%s|%s', $dataPoint->name, $dataPoint->tag)] = $dataPoint->value;
        }

        return $result;
    }
}
