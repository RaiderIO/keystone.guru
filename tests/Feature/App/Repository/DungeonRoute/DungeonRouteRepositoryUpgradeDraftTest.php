<?php

namespace Tests\Feature\App\Repository\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DungeonRouteRepository')]
#[Group(Tier::FULL)]
final class DungeonRouteRepositoryUpgradeDraftTest extends PublicTestCase
{
    private DungeonRouteRepositoryInterface $repository;

    /** @var array<int, int> */
    private array $createdDungeonRouteIds = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = app(DungeonRouteRepositoryInterface::class);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            DungeonRoute::query()->whereIn('id', $this->createdDungeonRouteIds)->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function findUpgradeDraftOf_givenRoutesWithADraftEach_returnsTheDraftOfTheGivenRoute(): void
    {
        // Arrange
        $otherOriginal = $this->createRoute();
        $this->createRoute(['upgrade_of_dungeon_route_id' => $otherOriginal->id]);
        $original = $this->createRoute();
        $draft    = $this->createRoute(['upgrade_of_dungeon_route_id' => $original->id]);

        // Act
        $found       = $this->repository->findUpgradeDraftOf($original->id);
        $foundOrFail = $this->repository->findUpgradeDraftOfOrFail($original->id);
        $foundId     = $this->repository->findUpgradeDraftIdOf($original->id);

        // Assert
        $this->assertSame($draft->id, $found?->id);
        $this->assertSame($draft->id, $foundOrFail->id);
        $this->assertSame($draft->id, $foundId);
    }

    #[Test]
    public function findUpgradeDraftOf_givenRouteWithoutADraft_returnsNull(): void
    {
        // Arrange
        $otherOriginal = $this->createRoute();
        $this->createRoute(['upgrade_of_dungeon_route_id' => $otherOriginal->id]);
        $original = $this->createRoute();

        // Act
        $found   = $this->repository->findUpgradeDraftOf($original->id);
        $foundId = $this->repository->findUpgradeDraftIdOf($original->id);

        // Assert
        $this->assertNull($found);
        $this->assertNull($foundId);
        $this->assertThrows(fn() => $this->repository->findUpgradeDraftOfOrFail($original->id), ModelNotFoundException::class);
    }

    #[Test]
    public function findByIdForUpdate_givenRoute_returnsTheRouteAndLocksIt(): void
    {
        // Arrange
        $this->createRoute();
        $dungeonRoute = $this->createRoute();
        $queries      = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        // Act
        $found = DB::transaction(fn(): ?DungeonRoute => $this->repository->findByIdForUpdate($dungeonRoute->id));

        // Assert
        $this->assertSame($dungeonRoute->id, $found?->id);
        $this->assertCount(1, $queries);
        $this->assertStringEndsWith('for update', $queries[0]);
    }

    #[Test]
    public function updateById_givenColumnThatIsNotFillable_writesItToThatRouteOnlyAndTouchesUpdatedAt(): void
    {
        // Arrange
        $dungeonRoute = $this->createRoute();
        $otherRoute   = $this->createRoute();
        $longAgo      = now()->subYear()->startOfSecond();
        DungeonRoute::query()->whereIn('id', [$dungeonRoute->id, $otherRoute->id])->toBase()->update([
            'demo'       => 0,
            'updated_at' => $longAgo->toDateTimeString(),
        ]);

        // Act
        $updatedCount = $this->repository->updateById($dungeonRoute->id, ['demo' => 1]);

        // Assert
        $dungeonRoute->refresh();
        $otherRoute->refresh();
        $this->assertSame(1, $updatedCount);
        $this->assertEquals(1, $dungeonRoute->demo);
        $this->assertTrue($dungeonRoute->updated_at->isAfter($longAgo));
        $this->assertEquals(0, $otherRoute->demo);
        $this->assertTrue($otherRoute->updated_at->equalTo($longAgo));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createRoute(array $attributes = []): DungeonRoute
    {
        $dungeonRoute                   = DungeonRoute::factory()->create(['expires_at' => null, ...$attributes]);
        $this->createdDungeonRouteIds[] = $dungeonRoute->id;

        return $dungeonRoute;
    }
}
