<?php

namespace Tests\Feature\App\Repository;

use App\Models\MDTImport;
use App\Repositories\Interfaces\MDTImportRepositoryInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('MDTImportRepository')]
#[Group(Tier::FULL)]
final class MDTImportRepositoryTest extends PublicTestCase
{
    private const int DUNGEON_ROUTE_ID       = 999_000_001;
    private const int OTHER_DUNGEON_ROUTE_ID = 999_000_002;
    private const int NEW_DUNGEON_ROUTE_ID   = 999_000_003;

    private MDTImportRepositoryInterface $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = app(MDTImportRepositoryInterface::class);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            MDTImport::query()
                ->whereIn('dungeon_route_id', [self::DUNGEON_ROUTE_ID, self::OTHER_DUNGEON_ROUTE_ID, self::NEW_DUNGEON_ROUTE_ID])
                ->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function deleteByDungeonRouteId_givenImportsOfTwoRoutes_deletesOnlyThoseOfTheGivenRoute(): void
    {
        // Arrange
        $this->createImport(self::DUNGEON_ROUTE_ID);
        $otherImport = $this->createImport(self::OTHER_DUNGEON_ROUTE_ID);

        // Act
        $deletedCount = $this->repository->deleteByDungeonRouteId(self::DUNGEON_ROUTE_ID);

        // Assert
        $this->assertSame(1, $deletedCount);
        $this->assertSame([$otherImport->id], $this->getImportIds());
    }

    #[Test]
    public function updateDungeonRouteId_givenImportsOfTwoRoutes_movesOnlyThoseOfTheOldRoute(): void
    {
        // Arrange
        $import      = $this->createImport(self::DUNGEON_ROUTE_ID);
        $otherImport = $this->createImport(self::OTHER_DUNGEON_ROUTE_ID);

        // Act
        $movedCount = $this->repository->updateDungeonRouteId(self::DUNGEON_ROUTE_ID, self::NEW_DUNGEON_ROUTE_ID);

        // Assert
        $this->assertSame(1, $movedCount);
        $this->assertSame(self::NEW_DUNGEON_ROUTE_ID, $import->refresh()->dungeon_route_id);
        $this->assertSame(self::OTHER_DUNGEON_ROUTE_ID, $otherImport->refresh()->dungeon_route_id);
    }

    private function createImport(int $dungeonRouteId): MDTImport
    {
        return MDTImport::create(['dungeon_route_id' => $dungeonRouteId, 'import_string' => 'test']);
    }

    /**
     * @return array<int, int>
     */
    private function getImportIds(): array
    {
        return MDTImport::query()
            ->whereIn('dungeon_route_id', [self::DUNGEON_ROUTE_ID, self::OTHER_DUNGEON_ROUTE_ID])
            ->pluck('id')
            ->all();
    }
}
