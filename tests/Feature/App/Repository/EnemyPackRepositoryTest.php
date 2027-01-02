<?php

namespace Tests\Feature\App\Repository;

use App\Models\Enemy;
use App\Models\EnemyPack;
use App\Models\Mapping\MapObjectFaction;
use App\Repositories\Database\EnemyPackRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('EnemyPackRepository')]
#[Group(Tier::FULL)]
final class EnemyPackRepositoryTest extends PublicTestCase
{
    use CreatesDungeon;

    private EnemyPackRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new EnemyPackRepository();
    }

    #[Test]
    public function getWithEnemyLocationsOnFloor_givenPacksElsewhere_returnsOnlyThePackThereWithItsEnemies(): void
    {
        // Arrange
        $dungeon        = $this->createDungeon();
        $otherDungeon   = $this->createDungeon();
        $floor          = $dungeon->floors()->firstOrFail();
        $mappingVersion = $dungeon->mappingVersions()->firstOrFail();
        $pack           = $this->createPack($mappingVersion->id, $floor->id);
        $this->createPack($mappingVersion->id, $otherDungeon->floors()->firstOrFail()->id);
        $this->createPack($otherDungeon->mappingVersions()->firstOrFail()->id, $floor->id);
        $enemy = Enemy::factory()->create([
            'mapping_version_id' => $mappingVersion->id,
            'floor_id'           => $floor->id,
            'enemy_pack_id'      => $pack->id,
            'lat'                => -100,
            'lng'                => 200,
        ]);

        // Act
        $result = $this->repository->getWithEnemyLocationsOnFloor($mappingVersion->id, $floor->id);

        // Assert
        $this->assertSame([$pack->id], $result->pluck('id')->all());
        $this->assertSame(['id', 'floor_id'], array_keys($result->firstOrFail()->getAttributes()));
        $this->assertTrue($result->firstOrFail()->relationLoaded('enemies'));
        $this->assertSame([$enemy->id], $result->firstOrFail()->enemies->pluck('id')->all());
        $this->assertSame(['id', 'enemy_pack_id', 'floor_id', 'lat', 'lng'], array_keys($result->firstOrFail()->enemies->firstOrFail()->getAttributes()));
    }

    #[Test]
    public function getByIdsWithFloor_givenIds_returnsOnlyThosePacksWithTheirFloor(): void
    {
        // Arrange
        $dungeon          = $this->createDungeon();
        $mappingVersionId = $dungeon->mappingVersions()->firstOrFail()->id;
        $floorId          = $dungeon->floors()->firstOrFail()->id;
        $firstPack        = $this->createPack($mappingVersionId, $floorId);
        $secondPack       = $this->createPack($mappingVersionId, $floorId);
        $this->createPack($mappingVersionId, $floorId);

        // Act
        $result = $this->repository->getByIdsWithFloor(collect([$secondPack->id, $firstPack->id]));

        // Assert
        $this->assertEqualsCanonicalizing([$firstPack->id, $secondPack->id], $result->pluck('id')->all());
        $this->assertTrue($result->firstOrFail()->relationLoaded('floor'));
    }

    private function createPack(int $mappingVersionId, int $floorId): EnemyPack
    {
        return EnemyPack::create([
            'mapping_version_id' => $mappingVersionId,
            'floor_id'           => $floorId,
            'teeming'            => null,
            'faction'            => MapObjectFaction::Any,
            'label'              => 'Test pack',
        ]);
    }
}
