<?php

namespace Tests\Feature\Console\Commands\CombatLog;

use App\Models\CombatLog\CombatLogWalkGraphContribution;
use App\Models\WalkGraph\WalkGraph;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\CreatesWalkGraphEdgeKeys;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('CombatLog')]
#[Group('WalkGraph')]
#[Group(Tier::FULL)]
final class BuildWalkGraphsTest extends PublicTestCase
{
    use CreatesWalkGraphEdgeKeys;

    private const int UI_MAP_ID = 9_990_701;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->cleanUpTestData();
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            $this->cleanUpTestData();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function handle_givenContributionsForAUiMap_buildsItsWalkGraph(): void
    {
        // Arrange
        CombatLogWalkGraphContribution::factory()
            ->withEdgeKeys([$this->edgeKey(0, 0, 1, 0), $this->edgeKey(1, 0, 2, 0)])
            ->create(['ui_map_id' => self::UI_MAP_ID]);

        // Act
        $exitCode = $this->artisan('combatlog:buildwalkgraphs')->run();

        // Assert
        $this->assertSame(0, $exitCode);
        $walkGraph = WalkGraph::query()->where('ui_map_id', self::UI_MAP_ID)->first();
        $this->assertNotNull($walkGraph);
        $this->assertSame(1, $walkGraph->run_count);
        $this->assertSame(2, $walkGraph->edge_count);
    }

    #[Test]
    public function handle_givenDistancesOnlyOption_buildsNoWalkGraph(): void
    {
        // Arrange
        CombatLogWalkGraphContribution::factory()
            ->withEdgeKeys([$this->edgeKey(0, 0, 1, 0)])
            ->create(['ui_map_id' => self::UI_MAP_ID]);

        // Act
        $this->artisan('combatlog:buildwalkgraphs', ['--distances-only' => true])
            ->expectsOutputToContain('pack distance(s)')
            ->assertExitCode(0);

        // Assert
        $this->assertFalse(WalkGraph::query()->where('ui_map_id', self::UI_MAP_ID)->exists());
    }

    private function cleanUpTestData(): void
    {
        CombatLogWalkGraphContribution::query()->where('ui_map_id', self::UI_MAP_ID)->delete();
        WalkGraph::query()->where('ui_map_id', self::UI_MAP_ID)->delete();
    }
}
