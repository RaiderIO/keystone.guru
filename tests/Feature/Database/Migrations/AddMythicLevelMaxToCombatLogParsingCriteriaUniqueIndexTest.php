<?php

namespace Tests\Feature\Database\Migrations;

use App\Models\CombatLog\CombatLogParsingCriterion;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Rolling back restores a unique index without mythic_level_max, so a top band and a spread band row on
 * the same floor have to be collapsed into one first.
 */
#[Group('CombatLog')]
#[Group('CombatLogParsingCriteriaMigration')]
#[Group(Tier::FULL)]
final class AddMythicLevelMaxToCombatLogParsingCriteriaUniqueIndexTest extends PublicTestCase
{
    private const int DUNGEON_ID       = 999905;
    private const int OTHER_DUNGEON_ID = 999906;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->deleteTestRows();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->deleteTestRows();

        parent::tearDown();
    }

    #[Test]
    public function down_givenAnOlderTopBandRowAndANewerSpreadBandRowOnTheSameFloor_keepsTheSpreadBandRow(): void
    {
        // Arrange
        $migration  = $this->requireMigration();
        $topBand    = CombatLogParsingCriterion::factory()->forDungeon(self::DUNGEON_ID)->forBand(17, null)->withCount(5)->create(['threshold' => 0]);
        $spreadBand = CombatLogParsingCriterion::factory()->forDungeon(self::DUNGEON_ID)->forBand(17, 18)->withCount(2)->create(['threshold' => 300]);

        try {
            // Act
            $migration->down();

            // Assert
            $this->assertNull(CombatLogParsingCriterion::query()->find($topBand->id));
            $this->assertSame(300, CombatLogParsingCriterion::query()->findOrFail($spreadBand->id)->threshold);
        } finally {
            $migration->up();
        }
    }

    #[Test]
    public function down_givenATopBandRowWithoutASpreadBandRowOnItsFloor_keepsTheTopBandRow(): void
    {
        // Arrange
        $migration  = $this->requireMigration();
        $topBand    = CombatLogParsingCriterion::factory()->forDungeon(self::DUNGEON_ID)->forBand(17, null)->create(['threshold' => 0]);
        $spreadBand = CombatLogParsingCriterion::factory()->forDungeon(self::OTHER_DUNGEON_ID)->forBand(17, 18)->create();

        try {
            // Act
            $migration->down();

            // Assert
            $this->assertNotNull(CombatLogParsingCriterion::query()->find($topBand->id));
            $this->assertNotNull(CombatLogParsingCriterion::query()->find($spreadBand->id));
        } finally {
            $migration->up();
        }
    }

    #[Test]
    public function up_givenATopBandRowAndASpreadBandRowOnTheSameFloor_allowsBoth(): void
    {
        // Arrange
        CombatLogParsingCriterion::factory()->forDungeon(self::DUNGEON_ID)->forBand(17, null)->create(['threshold' => 0]);

        // Act
        CombatLogParsingCriterion::factory()->forDungeon(self::DUNGEON_ID)->forBand(17, 18)->create();

        // Assert
        $this->assertSame(2, CombatLogParsingCriterion::query()->where('model_id', self::DUNGEON_ID)->count());
    }

    #[Test]
    public function down_givenTwoTopBandRowsOnTheSameFloor_keepsTheOlderOne(): void
    {
        // Arrange
        $migration = $this->requireMigration();
        $older     = CombatLogParsingCriterion::factory()->forDungeon(self::DUNGEON_ID)->forBand(17, null)->create();
        $newer     = CombatLogParsingCriterion::factory()->forDungeon(self::DUNGEON_ID)->forBand(17, null)->create();

        try {
            // Act
            $migration->down();

            // Assert
            $this->assertNotNull(CombatLogParsingCriterion::query()->find($older->id));
            $this->assertNull(CombatLogParsingCriterion::query()->find($newer->id));
        } finally {
            $migration->up();
        }
    }

    #[Test]
    public function up_givenTheNarrowerIndex_replacesItWithOneThatIncludesMythicLevelMax(): void
    {
        // Arrange
        $migration = $this->requireMigration();
        $migration->down();

        // Act
        $migration->up();

        // Assert
        $columnsByIndexName = collect(Schema::getIndexes('combat_log_parsing_criteria'))
            ->filter(static fn(array $index): bool => $index['unique'])
            ->mapWithKeys(static fn(array $index): array => [$index['name'] => $index['columns']]);

        $this->assertFalse($columnsByIndexName->has('clpc_version_class_id_date_band_unique'));
        $this->assertSame(
            ['combat_log_version', 'model_class', 'model_id', 'date', 'mythic_level_min', 'mythic_level_max'],
            $columnsByIndexName->get('clpc_version_class_id_date_band_min_max_unique'),
        );
    }

    private function requireMigration(): mixed
    {
        return require base_path('database/migrations/2026_09_19_120000_add_mythic_level_max_to_combat_log_parsing_criteria_unique_index.php');
    }

    private function deleteTestRows(): void
    {
        CombatLogParsingCriterion::query()
            ->whereIn('model_id', [self::DUNGEON_ID, self::OTHER_DUNGEON_ID])
            ->delete();
    }
}
