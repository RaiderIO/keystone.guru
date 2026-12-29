<?php

namespace Tests\Feature\App\Repository;

use App\Models\Brushline;
use App\Models\Path;
use App\Models\Polyline;
use App\Repositories\Database\PolylineRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('PolylineRepository')]
#[Group(Tier::FULL)]
final class PolylineRepositoryTest extends PublicTestCase
{
    /** No path or brushline has an id this high, so no polyline but the test's own has one of these owners. */
    private const int MODEL_ID = 2_000_000_001;

    private const int OTHER_MODEL_ID = 2_000_000_002;

    private PolylineRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new PolylineRepository();
    }

    #[Test]
    public function insertAndGetIds_givenOwnersOfSeveralModelClasses_returnsTheirIdsInInsertionOrder(): void
    {
        try {
            // Act - neither the owners nor the model classes are in the order the polylines are inserted in
            $result = $this->repository->insertAndGetIds([
                $this->makeAttributes(Path::class, self::OTHER_MODEL_ID, '#000001'),
                $this->makeAttributes(Brushline::class, self::MODEL_ID, '#000002'),
                $this->makeAttributes(Path::class, self::MODEL_ID, '#000003'),
            ], [
                Brushline::class => collect([self::MODEL_ID]),
                Path::class      => collect([self::MODEL_ID, self::OTHER_MODEL_ID]),
            ]);

            // Assert
            $this->assertCount(3, $result);
            $this->assertSame(
                ['#000001', '#000002', '#000003'],
                $result->map(static fn(int $id): string => Polyline::query()->findOrFail($id)->color)->all(),
            );
        } finally {
            $this->deletePolylines();
        }
    }

    #[Test]
    public function insertAndGetIds_givenPolylinesOfOtherOwners_leavesThoseOut(): void
    {
        try {
            // Act - the second polyline has another owner id, the third the same id on another model class
            $result = $this->repository->insertAndGetIds([
                $this->makeAttributes(Path::class, self::MODEL_ID, '#000001'),
                $this->makeAttributes(Path::class, self::OTHER_MODEL_ID, '#000002'),
                $this->makeAttributes(Brushline::class, self::MODEL_ID, '#000003'),
            ], [Path::class => collect([self::MODEL_ID])]);

            // Assert
            $this->assertSame(
                ['#000001'],
                $result->map(static fn(int $id): string => Polyline::query()->findOrFail($id)->color)->all(),
            );
            $this->assertSame(3, Polyline::query()->whereIn('model_id', [self::MODEL_ID, self::OTHER_MODEL_ID])->count());
        } finally {
            $this->deletePolylines();
        }
    }

    #[Test]
    public function insertAndGetIds_givenNoOwners_returnsNothing(): void
    {
        // Arrange - the seeded mapping has polylines the query must not return
        $this->assertTrue(Polyline::query()->exists());

        // Act
        $result = $this->repository->insertAndGetIds([], []);

        // Assert
        $this->assertCount(0, $result);
    }

    /**
     * @param  class-string         $modelClass
     * @return array<string, mixed>
     */
    private function makeAttributes(string $modelClass, int $modelId, string $color): array
    {
        return [
            'model_class'   => $modelClass,
            'model_id'      => $modelId,
            'color'         => $color,
            'weight'        => 2,
            'vertices_json' => '[]',
        ];
    }

    private function deletePolylines(): void
    {
        Polyline::query()->whereIn('model_id', [self::MODEL_ID, self::OTHER_MODEL_ID])->delete();
    }
}
