<?php

namespace Tests\Feature\Console\Commands\Scheduler\Telemetry;

use App\Models\Telemetry\TelemetryMetric;
use App\Service\Aws\AwsMetricsServiceInterface;
use App\Service\Aws\Dtos\S3BucketStorage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Scheduler')]
#[Group('Telemetry')]
#[Group(Tier::FULL)]
final class TelemetryDailyTest extends PublicTestCase
{
    #[Test]
    public function handle_givenUploadStorage_recordsUploadStorageGauges(): void
    {
        // Arrange
        $startId          = (int)TelemetryMetric::query()->max('id');
        $awsMetricService = $this->createStubPublic(AwsMetricsServiceInterface::class);
        $awsMetricService->method('getUserUploadsStorage')->willReturn(new S3BucketStorage('ksg-user-uploads', 5000.0, 42.0));
        app()->instance(AwsMetricsServiceInterface::class, $awsMetricService);

        try {
            // Act
            $exitCode = $this->artisan('scheduler:telemetrydaily')->run();

            // Assert
            $this->assertSame(0, $exitCode);
            $this->assertEquals(
                ['object_count' => 42.0, 'size_bytes' => 5000.0],
                TelemetryMetric::query()
                    ->where('id', '>', $startId)
                    ->where('measurement', TelemetryMetric::MEASUREMENT_UPLOAD_STORAGE)
                    ->orderBy('name')
                    ->pluck('value', 'name')
                    ->all(),
            );
        } finally {
            TelemetryMetric::query()->where('id', '>', $startId)->delete();
        }
    }
}
