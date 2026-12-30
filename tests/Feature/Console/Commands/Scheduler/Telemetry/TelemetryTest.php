<?php

namespace Tests\Feature\Console\Commands\Scheduler\Telemetry;

use App\Models\Telemetry\TelemetryMetric;
use App\Repositories\Interfaces\TeamRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Service\Aws\AwsMetricsServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Scheduler')]
#[Group('Telemetry')]
#[Group(Tier::FULL)]
final class TelemetryTest extends PublicTestCase
{
    #[Test]
    public function handle_givenUserAndTeamCounts_recordsEachUnderItsOwnName(): void
    {
        // Arrange
        $startId        = (int)TelemetryMetric::query()->max('id');
        $userRepository = $this->createStubPublic(UserRepositoryInterface::class);
        $userRepository->method('countAll')->willReturn(100);
        $userRepository->method('countWithoutOauthId')->willReturn(40);
        $userRepository->method('countByOauthProvider')->willReturnMap([['discord', 30], ['google', 20], ['battlenet', 10]]);
        $teamRepository = $this->createStubPublic(TeamRepositoryInterface::class);
        $teamRepository->method('countAll')->willReturn(7);
        app()->instance(UserRepositoryInterface::class, $userRepository);
        app()->instance(TeamRepositoryInterface::class, $teamRepository);
        app()->instance(AwsMetricsServiceInterface::class, $this->createStubPublic(AwsMetricsServiceInterface::class));

        try {
            // Act
            $exitCode = $this->artisan('scheduler:telemetry')->run();

            // Assert
            $this->assertSame(0, $exitCode);
            $this->assertEquals(
                ['all' => 100, 'keystoneguru' => 40, 'discord' => 30, 'google' => 20, 'battlenet' => 10],
                $this->getRecordedValues(TelemetryMetric::MEASUREMENT_USER_COUNT, $startId),
            );
            $this->assertEquals(['all' => 7], $this->getRecordedValues(TelemetryMetric::MEASUREMENT_TEAM_COUNT, $startId));
            $this->assertNotEmpty($this->getRecordedValues(TelemetryMetric::MEASUREMENT_DUNGEON_ROUTE_COUNT, $startId));
        } finally {
            TelemetryMetric::query()->where('id', '>', $startId)->delete();
        }
    }

    /**
     * @return array<string, float>
     */
    private function getRecordedValues(string $measurement, int $afterId): array
    {
        return TelemetryMetric::query()
            ->where('id', '>', $afterId)
            ->where('measurement', $measurement)
            ->pluck('value', 'name')
            ->all();
    }
}
