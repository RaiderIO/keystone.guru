<?php

namespace Tests\Feature\Console\Commands\CombatLog;

use App\Console\Commands\CombatLog\BuildNpcWorthMetrics;
use App\Models\AffixGroup\AffixGroup;
use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Models\Dungeon;
use App\Models\Npc\NpcWorthMetric;
use App\Models\Season;
use App\Models\Telemetry\TelemetryMetric;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;

#[Group('Console')]
#[Group('CombatLog')]
#[Group('NpcWorth')]
final class BuildNpcWorthMetricsTest extends PublicTestCase
{
    use CreatesDungeon;

    private const int NPC_ID = 999_999_701;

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
            CombatLogNpcWorthObservation::query()->where('npc_id', self::NPC_ID)->delete();
            NpcWorthMetric::query()->where('npc_id', self::NPC_ID)->delete();

            // Every run records its own duration through trackTime()
            TelemetryMetric::query()
                ->where('id', '>', $this->telemetryMetricMaxIdBefore)
                ->where('measurement', TelemetryMetric::MEASUREMENT_SCHEDULER)
                ->where('name', 'combatlog:buildnpcworthmetrics')
                ->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function handle_givenADungeonKey_buildsOnlyThatDungeonAndPrintsASummary(): void
    {
        // Arrange
        $dungeon      = $this->createDungeon();
        $otherDungeon = $this->createDungeon();
        $this->observe($dungeon, 10);
        $this->observe($dungeon, 18);
        $this->observe($otherDungeon, 10);

        // Act
        $this->artisan(BuildNpcWorthMetrics::class, ['--dungeon' => $dungeon->key])
            ->expectsOutput(sprintf('%s: 2 run(s), 2 row(s)', $dungeon->key))
            ->assertSuccessful();

        // Assert
        $rows = NpcWorthMetric::query()->where('npc_id', self::NPC_ID)->get();
        $this->assertCount(2, $rows);
        $this->assertSame([$dungeon->id], $rows->pluck('dungeon_id')->unique()->values()->all());
    }

    #[Test]
    public function handle_givenAnUnknownDungeonKey_fails(): void
    {
        // Act
        $this->artisan(BuildNpcWorthMetrics::class, ['--dungeon' => 'not_a_dungeon_key'])
            ->expectsOutput('Dungeon not_a_dungeon_key not found')
            ->assertFailed();
    }

    private function observe(Dungeon $dungeon, int $keyLevel): void
    {
        CombatLogNpcWorthObservation::factory()->create([
            'dungeon_id'     => $dungeon->id,
            'npc_id'         => self::NPC_ID,
            'key_level'      => $keyLevel,
            'affix_group_id' => AffixGroup::query()->where('season_id', Season::SEASON_TWW_S3)->orderBy('id')->value('id'),
        ]);
    }
}
