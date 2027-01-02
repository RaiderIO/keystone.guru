<?php

namespace Tests\Feature\App\Repository\Mapping;

use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Database\Mapping\MappingVersionRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('MappingVersionRepository')]
#[Group(Tier::FULL)]
final class MappingVersionRepositoryFindForDungeonTest extends PublicTestCase
{
    use CreatesDungeon;

    private MappingVersionRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new MappingVersionRepository();
    }

    #[Test]
    public function findForDungeon_givenIdOfTheDungeon_returnsThatMappingVersion(): void
    {
        // Arrange - the second version, so that the dungeon alone does not decide
        $dungeon        = $this->createDungeon();
        $mappingVersion = MappingVersion::create([
            'game_version_id'       => GameVersion::getDefaultGameVersion()->id,
            'dungeon_id'            => $dungeon->id,
            'version'               => 2,
            'enemy_forces_required' => 100,
            'timer_max_seconds'     => 1800,
        ]);

        // Act
        $result = $this->repository->findForDungeon($dungeon->id, $mappingVersion->id);

        // Assert
        $this->assertSame($mappingVersion->id, $result?->id);
    }

    #[Test]
    public function findForDungeon_givenIdOfAnotherDungeon_returnsNull(): void
    {
        // Arrange
        $dungeon             = $this->createDungeon();
        $otherMappingVersion = $this->createDungeon()->mappingVersions()->firstOrFail();

        // Act
        $result = $this->repository->findForDungeon($dungeon->id, $otherMappingVersion->id);

        // Assert
        $this->assertNull($result);
    }
}
