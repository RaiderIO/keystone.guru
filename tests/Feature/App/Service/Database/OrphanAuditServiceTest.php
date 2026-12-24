<?php

namespace Tests\Feature\App\Service\Database;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\KillZone\KillZone;
use App\Service\Database\Dtos\OrphanAuditRelation;
use App\Service\Database\Dtos\OrphanAuditResult;
use App\Service\Database\OrphanAuditService;
use App\Service\Database\OrphanAuditServiceInterface;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('OrphanAuditService')]
final class OrphanAuditServiceTest extends PublicTestCase
{
    /** No dungeon route will ever get this id; seeded data stays far below it. */
    private const int MISSING_DUNGEON_ROUTE_ID = 2_000_000_000;

    #[Test]
    public function discoverRelations_givenBelongsTo_returnsItsChildAndParentColumns(): void
    {
        // Arrange
        $service = app(OrphanAuditServiceInterface::class);

        // Act
        $relation = $this->findRelation($service->discoverRelations(false), 'kill_zones', 'dungeon_route_id');

        // Assert
        $this->assertSame(OrphanAuditRelation::KIND_BELONGS_TO, $relation->kind);
        $this->assertSame('dungeon_routes', $relation->parentTable);
        $this->assertSame('id', $relation->parentKey);
        $this->assertContains(sprintf('%s::dungeonRoute', KillZone::class), $relation->sources);
    }

    #[Test]
    public function discoverRelations_givenBelongsToMany_returnsBothPivotColumns(): void
    {
        // Arrange
        $service = app(OrphanAuditServiceInterface::class);

        // Act
        $relations = $service->discoverRelations(false);

        // Assert
        $routeSide = $this->findRelation($relations, 'dungeon_route_affix_groups', 'dungeon_route_id');
        $affixSide = $this->findRelation($relations, 'dungeon_route_affix_groups', 'affix_group_id');
        $this->assertSame(OrphanAuditRelation::KIND_BELONGS_TO_MANY, $routeSide->kind);
        $this->assertSame('dungeon_routes', $routeSide->parentTable);
        $this->assertSame('affix_groups', $affixSide->parentTable);
        $this->assertContains(sprintf('%s::affixes', DungeonRoute::class), $affixSide->sources);
    }

    #[Test]
    public function discoverRelations_givenIncludeCombatLogFalse_returnsNoCombatLogRelations(): void
    {
        // Arrange
        $service          = app(OrphanAuditServiceInterface::class);
        $touchesCombatLog = static fn(OrphanAuditRelation $relation): bool => $relation->touchesConnection(OrphanAuditService::COMBAT_LOG_CONNECTION);

        // Act
        $withCombatLog    = $service->discoverRelations(true);
        $withoutCombatLog = $service->discoverRelations(false);

        // Assert
        $this->assertTrue($withCombatLog->contains($touchesCombatLog));
        $this->assertFalse($withoutCombatLog->contains($touchesCombatLog));
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function auditRelation_givenOrphanedRow_countsOnlyTheOrphanAndReportsItsValue(): void
    {
        // Arrange
        $service  = app(OrphanAuditServiceInterface::class);
        $relation = $this->findRelation($service->discoverRelations(false), 'kill_zones', 'dungeon_route_id');
        $before   = $service->auditRelation($relation, 60);

        $dungeonRoute = DungeonRoute::factory()->create();
        $killZoneIds  = [];

        try {
            $killZoneIds[] = KillZone::factory()->create(['dungeon_route_id' => $dungeonRoute->id])->id;
            for ($i = 0; $i < 3; $i++) {
                $killZoneIds[] = KillZone::factory()->create(['dungeon_route_id' => self::MISSING_DUNGEON_ROUTE_ID])->id;
            }

            // Act
            $result = $service->auditRelation($relation, 60);

            // Assert
            $this->assertSame(OrphanAuditResult::STATUS_OK, $result->status);
            $this->assertSame(3, $result->orphanCount - $before->orphanCount);
            $this->assertContains(
                ['value' => (string)self::MISSING_DUNGEON_ROUTE_ID, 'orphans' => 3],
                $result->topOrphanValues,
            );
        } finally {
            KillZone::query()->whereIn('id', $killZoneIds)->delete();
            $dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function auditRelation_givenMoreDanglingValuesThanItLists_countsEveryOrphan(): void
    {
        // Arrange
        $service  = app(OrphanAuditServiceInterface::class);
        $relation = $this->findRelation($service->discoverRelations(false), 'kill_zones', 'dungeon_route_id');
        $before   = $service->auditRelation($relation, 60);

        $killZoneIds = [];

        try {
            for ($i = 1; $i <= 7; $i++) {
                $killZoneIds[] = KillZone::factory()->create(['dungeon_route_id' => self::MISSING_DUNGEON_ROUTE_ID + $i])->id;
            }

            // Act
            $result = $service->auditRelation($relation, 60);

            // Assert
            $this->assertSame(OrphanAuditResult::STATUS_OK, $result->status);
            $this->assertSame(7, $result->orphanCount - $before->orphanCount);
            $this->assertCount(5, $result->topOrphanValues);
        } finally {
            KillZone::query()->whereIn('id', $killZoneIds)->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function auditRelation_givenColumnMissingFromSchema_returnsSchemaMismatch(): void
    {
        // Arrange
        $service    = app(OrphanAuditServiceInterface::class);
        $connection = (string)config('database.default');
        $relation   = new OrphanAuditRelation(
            OrphanAuditRelation::KIND_BELONGS_TO,
            ['Test::missingColumn'],
            $connection,
            'kill_zones',
            'column_that_does_not_exist_id',
            $connection,
            'dungeon_routes',
            'id',
        );

        // Act
        $result = $service->auditRelation($relation, 60);

        // Assert
        $this->assertSame(OrphanAuditResult::STATUS_SCHEMA_MISMATCH, $result->status);
        $this->assertNull($result->orphanCount);
        $this->assertStringContainsString('column_that_does_not_exist_id', (string)$result->message);
    }

    #[Test]
    public function auditRelation_givenPolymorphicRelation_returnsSkippedWithoutQuerying(): void
    {
        // Arrange
        $service    = app(OrphanAuditServiceInterface::class);
        $connection = (string)config('database.default');
        $relation   = new OrphanAuditRelation(
            OrphanAuditRelation::KIND_POLYMORPHIC,
            ['Test::morph'],
            $connection,
            'table_that_does_not_exist',
            'model_id',
            $connection,
            '<model_class>',
            'id',
        );

        // Act
        $result = $service->auditRelation($relation, 60);

        // Assert
        $this->assertSame(OrphanAuditResult::STATUS_SKIPPED, $result->status);
        $this->assertNull($result->orphanCount);
    }

    #[Test]
    public function buildOrphanCountSql_givenDatabaseNameWithDots_quotesItAsOneIdentifier(): void
    {
        // Arrange
        $service = app(OrphanAuditServiceInterface::class);
        config(['database.connections.orphan_audit_dotted' => [
            ...config(sprintf('database.connections.%s', config('database.default'))),
            'database' => 'keystone.guru.dotted',
        ]]);
        $relation = new OrphanAuditRelation(
            OrphanAuditRelation::KIND_BELONGS_TO,
            ['Test::dotted'],
            'orphan_audit_dotted',
            'kill_zones',
            'dungeon_route_id',
            'orphan_audit_dotted',
            'dungeon_routes',
            'id',
        );

        try {
            // Act
            $sql = $service->buildOrphanCountSql($relation);

            // Assert
            $this->assertStringContainsString('FROM `keystone.guru.dotted`.`kill_zones` AS c', (string)$sql);
            $this->assertStringContainsString('LEFT JOIN `keystone.guru.dotted`.`dungeon_routes` AS p', (string)$sql);
        } finally {
            DB::purge('orphan_audit_dotted');
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function buildAuditSql_givenRelations_returnsOneStatementWithARowPerJoinableRelation(): void
    {
        // Arrange
        $service     = app(OrphanAuditServiceInterface::class);
        $relations   = $service->discoverRelations(false);
        $killZones   = $this->findRelation($relations, 'kill_zones', 'dungeon_route_id');
        $affixes     = $this->findRelation($relations, 'dungeon_route_affix_groups', 'affix_group_id');
        $polymorphic = new OrphanAuditRelation(
            OrphanAuditRelation::KIND_POLYMORPHIC,
            ['Test::morph'],
            $killZones->childConnection,
            'polylines',
            'model_id',
            $killZones->childConnection,
            '<model_class>',
            'id',
        );

        // Act
        $sql = $service->buildAuditSql(collect([
            $killZones->getKey()   => $killZones,
            $affixes->getKey()     => $affixes,
            $polymorphic->getKey() => $polymorphic,
        ]));

        // Assert
        $rows = DB::select($sql);
        $this->assertEqualsCanonicalizing(
            [$killZones->getKey(), $affixes->getKey()],
            array_map(static fn(object $row): string => (string)data_get($row, 'relation_key'), $rows),
        );
        $this->assertStringContainsString(sprintf('-- skipped: %s', $polymorphic->getKey()), $sql);
    }

    /**
     * @param \Illuminate\Support\Collection<string, OrphanAuditRelation> $relations
     */
    private function findRelation($relations, string $childTable, string $childKey): OrphanAuditRelation
    {
        $relation = $relations->first(
            static fn(OrphanAuditRelation $relation): bool => $relation->childTable === $childTable && $relation->childKey === $childKey,
        );
        $this->assertNotNull($relation, sprintf('No relation discovered for %s.%s', $childTable, $childKey));

        return $relation;
    }
}
