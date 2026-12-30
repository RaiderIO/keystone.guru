<?php

namespace Tests\Feature\App\Repository;

use App\Models\Dungeon;
use App\Models\DungeonTransport;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Database\DungeonTransportRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DungeonTransportRepository')]
#[Group(Tier::FULL)]
final class DungeonTransportRepositoryTest extends PublicTestCase
{
    use CreatesDungeon;

    private DungeonTransportRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new DungeonTransportRepository();
    }

    #[Test]
    public function getWithTargetDungeonInMappingVersion_givenTransportsWithoutTargetOrElsewhere_returnsOnlyTheOneLeadingAway(): void
    {
        // Arrange
        $dungeon             = $this->createDungeon();
        $targetDungeon       = $this->createDungeon();
        $mappingVersion      = $dungeon->mappingVersions()->firstOrFail();
        $otherMappingVersion = $targetDungeon->mappingVersions()->firstOrFail();
        $transport           = $this->createTransport($mappingVersion, $dungeon, $targetDungeon);
        $this->createTransport($mappingVersion, $dungeon, null);
        $this->createTransport($otherMappingVersion, $targetDungeon, $dungeon);

        // Act
        $result = $this->repository->getWithTargetDungeonInMappingVersion($mappingVersion);

        // Assert
        $this->assertSame([$transport->id], $result->pluck('id')->all());
        $this->assertTrue($result->firstOrFail()->relationLoaded('targetDungeon'));
        $loadedTarget = $result->firstOrFail()->targetDungeon;
        self::assertNotNull($loadedTarget);
        $this->assertSame($targetDungeon->id, $loadedTarget->id);
        $this->assertTrue($loadedTarget->relationLoaded('mappingVersions'));
        $this->assertTrue($loadedTarget->relationLoaded('floors'));
    }

    private function createTransport(MappingVersion $mappingVersion, Dungeon $dungeon, ?Dungeon $targetDungeon): DungeonTransport
    {
        return DungeonTransport::factory()->create([
            'mapping_version_id' => $mappingVersion->id,
            'floor_id'           => $dungeon->floors()->firstOrFail()->id,
            'target_dungeon_id'  => $targetDungeon?->id,
            'link_key'           => uniqid(),
        ]);
    }
}
