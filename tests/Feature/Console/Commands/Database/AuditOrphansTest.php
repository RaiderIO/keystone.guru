<?php

namespace Tests\Feature\Console\Commands\Database;

use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('AuditOrphans')]
#[Group(Tier::FULL)]
final class AuditOrphansTest extends PublicTestCase
{
    #[Test]
    public function handle_givenSqlOption_printsOneUnionAllStatementForTheFilteredRelations(): void
    {
        // Arrange

        // Act
        $exitCode = Artisan::call('db:auditorphans', [
            '--sql'      => true,
            '--relation' => ['kill_zones.dungeon_route_id>', 'kill_zones.floor_id>'],
        ]);

        // Assert
        $output = Artisan::output();
        $this->assertSame(0, $exitCode);
        $this->assertSame(1, substr_count($output, 'UNION ALL'));
        $this->assertStringContainsString('kill_zones.dungeon_route_id>', $output);
        $this->assertStringContainsString('kill_zones.floor_id>', $output);
        $this->assertStringNotContainsString('brushlines', $output);
    }

    #[Test]
    public function handle_givenRelationFilter_auditsOnlyThatRelation(): void
    {
        // Arrange

        // Act
        $exitCode = Artisan::call('db:auditorphans', [
            '--relation' => ['kill_zones.dungeon_route_id>'],
        ]);

        // Assert
        $output = Artisan::output();
        $this->assertSame(0, $exitCode);
        $this->assertMatchesRegularExpression('/kill_zones\.dungeon_route_id>\S+\s+\|\s+ok\s+\|/', $output);
        $this->assertStringNotContainsString('kill_zones.floor_id>', $output);
    }
}
