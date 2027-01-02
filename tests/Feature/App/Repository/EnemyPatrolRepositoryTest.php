<?php

namespace Tests\Feature\App\Repository;

use App\Models\EnemyPatrol;
use App\Models\Polyline;
use App\Repositories\Database\EnemyPatrolRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('EnemyPatrolRepository')]
#[Group(Tier::FULL)]
final class EnemyPatrolRepositoryTest extends PublicTestCase
{
    use CreatesDungeon;

    private EnemyPatrolRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new EnemyPatrolRepository();
    }

    #[Test]
    public function getWithPolylineByIds_givenAnotherPatrol_returnsOnlyTheRequestedOneWithItsPolyline(): void
    {
        // Arrange
        $dungeon        = $this->createDungeon();
        $mappingVersion = $dungeon->mappingVersions()->firstOrFail();
        $floorId        = $dungeon->floors()->firstOrFail()->id;
        $patrol         = $this->createPatrol($mappingVersion->id, $floorId);
        $this->createPatrol($mappingVersion->id, $floorId);
        $polyline = Polyline::create([
            'model_id'       => $patrol->id,
            'model_class'    => EnemyPatrol::class,
            'color'          => '#ff0000',
            'color_animated' => null,
            'weight'         => 3,
            'vertices_json'  => '[]',
        ]);
        $patrol->update(['polyline_id' => $polyline->id]);

        try {
            // Act
            $result = $this->repository->getWithPolylineByIds(collect([$patrol->id]));

            // Assert
            $this->assertSame([$patrol->id], $result->pluck('id')->all());
            $this->assertTrue($result->firstOrFail()->relationLoaded('polyline'));
            $this->assertSame($polyline->id, $result->firstOrFail()->polyline?->id);
        } finally {
            Polyline::query()->whereKey($polyline->id)->delete();
        }
    }

    #[Test]
    public function countByMappingVersion_givenPatrolsInTwoMappingVersions_returnsTheCountOfTheGivenOne(): void
    {
        // Arrange
        $dungeon        = $this->createDungeon();
        $otherDungeon   = $this->createDungeon();
        $floorId        = $dungeon->floors()->firstOrFail()->id;
        $mappingVersion = $dungeon->mappingVersions()->firstOrFail();
        $this->createPatrol($mappingVersion->id, $floorId);
        $this->createPatrol($mappingVersion->id, $floorId);
        $this->createPatrol($otherDungeon->mappingVersions()->firstOrFail()->id, $floorId);

        // Act
        $result = $this->repository->countByMappingVersion($mappingVersion);

        // Assert
        $this->assertSame(2, $result);
    }

    private function createPatrol(int $mappingVersionId, int $floorId): EnemyPatrol
    {
        return EnemyPatrol::create([
            'mapping_version_id' => $mappingVersionId,
            'floor_id'           => $floorId,
            'polyline_id'        => -1,
            'teeming'            => null,
            'faction'            => 'any',
        ]);
    }
}
