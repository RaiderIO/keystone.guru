<?php

namespace Tests\Feature\Console\Commands\CombatLog;

use App\Console\Commands\CombatLog\PruneWorthObservationsCommand;
use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Models\CombatLog\CombatLogPullObservation;
use App\Models\Telemetry\TelemetryMetric;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('CombatLog')]
#[Group('NpcWorth')]
#[Group(Tier::FULL)]
final class PruneWorthObservationsCommandTest extends PublicTestCase
{
    /** @var array<int, int> */
    private array $createdNpcObservationIds = [];

    /** @var array<int, int> */
    private array $createdPullObservationIds = [];

    private int $telemetryMetricMaxIdBefore;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->telemetryMetricMaxIdBefore = (int)TelemetryMetric::query()->max('id');
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            CombatLogNpcWorthObservation::query()->whereIn('id', $this->createdNpcObservationIds)->delete();
            CombatLogPullObservation::query()->whereIn('id', $this->createdPullObservationIds)->delete();

            // Every run records its own duration through trackTime()
            TelemetryMetric::query()
                ->where('id', '>', $this->telemetryMetricMaxIdBefore)
                ->where('measurement', TelemetryMetric::MEASUREMENT_SCHEDULER)
                ->where('name', 'combatlog:pruneworthobservations')
                ->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function handle_givenObservationsOnBothSidesOfTheDefaultRetention_deletesOnlyTheOlderOnes(): void
    {
        // Arrange
        $oldNpc     = $this->createNpcObservation(Carbon::now()->subDays(61));
        $recentNpc  = $this->createNpcObservation(Carbon::now()->subDays(59));
        $oldPull    = $this->createPullObservation(Carbon::now()->subDays(61));
        $recentPull = $this->createPullObservation(Carbon::now()->subDays(59));

        // Act
        $this->artisan(PruneWorthObservationsCommand::class)->assertSuccessful();

        // Assert
        $this->assertFalse(CombatLogNpcWorthObservation::query()->whereKey($oldNpc->id)->exists());
        $this->assertTrue(CombatLogNpcWorthObservation::query()->whereKey($recentNpc->id)->exists());
        $this->assertFalse(CombatLogPullObservation::query()->whereKey($oldPull->id)->exists());
        $this->assertTrue(CombatLogPullObservation::query()->whereKey($recentPull->id)->exists());
    }

    #[Test]
    public function handle_givenAConfiguredRetention_deletesObservationsOlderThanIt(): void
    {
        // Arrange
        config(['keystoneguru.combat_log_worth_observations.retention_days' => 10]);
        $oldNpc     = $this->createNpcObservation(Carbon::now()->subDays(11));
        $recentNpc  = $this->createNpcObservation(Carbon::now()->subDays(9));
        $oldPull    = $this->createPullObservation(Carbon::now()->subDays(11));
        $recentPull = $this->createPullObservation(Carbon::now()->subDays(9));

        // Act
        $this->artisan(PruneWorthObservationsCommand::class)->assertSuccessful();

        // Assert
        $this->assertFalse(CombatLogNpcWorthObservation::query()->whereKey($oldNpc->id)->exists());
        $this->assertTrue(CombatLogNpcWorthObservation::query()->whereKey($recentNpc->id)->exists());
        $this->assertFalse(CombatLogPullObservation::query()->whereKey($oldPull->id)->exists());
        $this->assertTrue(CombatLogPullObservation::query()->whereKey($recentPull->id)->exists());
    }

    private function createNpcObservation(Carbon $createdAt): CombatLogNpcWorthObservation
    {
        $observation = CombatLogNpcWorthObservation::factory()->create([
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        $this->createdNpcObservationIds[] = $observation->id;

        return $observation;
    }

    private function createPullObservation(Carbon $createdAt): CombatLogPullObservation
    {
        $observation = CombatLogPullObservation::factory()->create([
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        $this->createdPullObservationIds[] = $observation->id;

        return $observation;
    }
}
