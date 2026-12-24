<?php

namespace Tests\Feature\Database\Migrations;

use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The migration alters the schema, which MySQL commits implicitly, so a transaction cannot undo it.
 * Each test starts from the migrated schema and always ends back on it.
 */
#[Group('Migrations')]
#[Group(Tier::FULL)]
final class DropTimewalkingEventsTableTest extends PublicTestCase
{
    private const MIGRATION = 'migrations/2026_12_14_000000_drop_timewalking_events_table.php';

    #[Test]
    public function up_givenTheTimewalkingEventsTable_dropsIt(): void
    {
        // Arrange
        $migration = require database_path(self::MIGRATION);

        try {
            $migration->down();
            $this->assertTrue(Schema::hasTable('timewalking_events'));

            // Act
            $migration->up();

            // Assert
            $this->assertFalse(Schema::hasTable('timewalking_events'));
        } finally {
            $migration->up();
        }
    }

    #[Test]
    public function down_givenNoTable_recreatesItWithItsColumns(): void
    {
        // Arrange
        $migration = require database_path(self::MIGRATION);

        try {
            $this->assertFalse(Schema::hasTable('timewalking_events'));

            // Act
            $migration->down();

            // Assert
            $this->assertSame(
                ['id', 'expansion_id', 'key', 'name', 'start', 'start_duration_weeks', 'week_interval'],
                Schema::getColumnListing('timewalking_events'),
            );
        } finally {
            $migration->up();
        }
    }
}
