<?php

namespace Tests\Feature\App\Repository\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Repositories\Database\DungeonRoute\DungeonRouteRepository;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DungeonRouteRepository')]
#[Group(Tier::FULL)]
final class DungeonRouteRepositoryByIdsTest extends PublicTestCase
{
    private DungeonRouteRepository $repository;

    private DungeonRoute $dungeonRoute;

    private DungeonRoute $otherDungeonRoute;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $repository = app(DungeonRouteRepositoryInterface::class);
        $this->assertInstanceOf(DungeonRouteRepository::class, $repository);
        $this->repository = $repository;

        $this->dungeonRoute      = $this->createDungeonRoute();
        $this->otherDungeonRoute = $this->createDungeonRoute();
    }

    #[Test]
    public function getByIdsWithDungeon_givenIds_returnsOnlyThoseRoutesWithTheirDungeon(): void
    {
        // Act
        $result = $this->repository->getByIdsWithDungeon(collect([$this->dungeonRoute->id]));

        // Assert
        $this->assertSame([$this->dungeonRoute->id], $result->pluck('id')->all());
        $this->assertTrue($result->firstOrFail()->relationLoaded('dungeon'));
    }

    #[Test]
    public function getForAutoRouteCoverage_givenIds_returnsOnlyThoseRoutesKeyedByIdWithTheColumnsOfThePage(): void
    {
        // Act
        $result = $this->repository->getForAutoRouteCoverage([$this->otherDungeonRoute->id]);

        // Assert
        $this->assertSame([$this->otherDungeonRoute->id], $result->keys()->all());

        $dungeonRoute = $result->firstOrFail();
        $this->assertEqualsCanonicalizing(
            ['id', 'public_key', 'dungeon_id', 'mapping_version_id', 'title', 'enemy_forces'],
            array_keys($dungeonRoute->getAttributes()),
        );
        $this->assertTrue($dungeonRoute->relationLoaded('dungeon'));
        $this->assertTrue($dungeonRoute->relationLoaded('mappingVersion'));
    }

    #[Test]
    public function getPublicKeysByIds_givenIds_returnsOnlyThosePublicKeysKeyedById(): void
    {
        // Act
        $result = $this->repository->getPublicKeysByIds(collect([$this->dungeonRoute->id]));

        // Assert
        $this->assertSame([$this->dungeonRoute->id => $this->dungeonRoute->public_key], $result->all());
    }

    private function createDungeonRoute(): DungeonRoute
    {
        $dungeonRoute = DungeonRoute::factory()->create();
        $this->beforeApplicationDestroyed(static fn() => $dungeonRoute->delete());

        return $dungeonRoute;
    }
}
