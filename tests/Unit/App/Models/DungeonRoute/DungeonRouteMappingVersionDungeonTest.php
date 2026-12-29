<?php

namespace Tests\Unit\App\Models\DungeonRoute;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Mapping\MappingVersion;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Models')]
#[Group('DungeonRoute')]
final class DungeonRouteMappingVersionDungeonTest extends PublicTestCase
{
    private const int DUNGEON_ID = 5;

    private const int OTHER_DUNGEON_ID = 6;

    #[Test]
    public function getMappingVersionOrFail_givenLoadedDungeonOfTheMappingVersion_returnsMappingVersionWithThatDungeon(): void
    {
        // Arrange
        $dungeon        = new Dungeon()->forceFill(['id' => self::DUNGEON_ID]);
        $mappingVersion = new MappingVersion()->forceFill(['dungeon_id' => self::DUNGEON_ID]);
        $route          = new DungeonRoute()->forceFill(['dungeon_id' => self::DUNGEON_ID])
            ->setRelation('dungeon', $dungeon)
            ->setRelation('mappingVersion', $mappingVersion);

        // Act
        $result = $route->getMappingVersionOrFail();

        // Assert
        $this->assertSame($mappingVersion, $result);
        $this->assertTrue($result->relationLoaded('dungeon'));
        $this->assertSame($dungeon, $result->dungeon);
    }

    #[Test]
    public function getMappingVersionOrFail_givenMappingVersionOfAnotherDungeon_returnsMappingVersionWithoutTheRoutesDungeon(): void
    {
        // Arrange
        $mappingVersion = new MappingVersion()->forceFill(['dungeon_id' => self::OTHER_DUNGEON_ID]);
        $route          = new DungeonRoute()->forceFill(['dungeon_id' => self::DUNGEON_ID])
            ->setRelation('dungeon', new Dungeon()->forceFill(['id' => self::DUNGEON_ID]))
            ->setRelation('mappingVersion', $mappingVersion);

        // Act
        $result = $route->getMappingVersionOrFail();

        // Assert
        $this->assertSame($mappingVersion, $result);
        $this->assertFalse($result->relationLoaded('dungeon'));
    }

    #[Test]
    public function getMappingVersionOrFail_givenMappingVersionThatHasItsDungeon_returnsMappingVersionWithItsOwnDungeon(): void
    {
        // Arrange
        $ownDungeon     = new Dungeon()->forceFill(['id' => self::DUNGEON_ID]);
        $mappingVersion = new MappingVersion()->forceFill(['dungeon_id' => self::DUNGEON_ID])->setRelation('dungeon', $ownDungeon);
        $route          = new DungeonRoute()->forceFill(['dungeon_id' => self::DUNGEON_ID])
            ->setRelation('dungeon', new Dungeon()->forceFill(['id' => self::DUNGEON_ID]))
            ->setRelation('mappingVersion', $mappingVersion);

        // Act
        $result = $route->getMappingVersionOrFail();

        // Assert
        $this->assertSame($ownDungeon, $result->dungeon);
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function getMappingVersionOrFail_givenRouteWithoutLoadedDungeon_returnsMappingVersionWithoutDungeon(): void
    {
        // Arrange
        $mappingVersion = new MappingVersion()->forceFill(['dungeon_id' => self::DUNGEON_ID]);
        $route          = new DungeonRoute()->forceFill(['dungeon_id' => self::DUNGEON_ID])->setRelation('mappingVersion', $mappingVersion);

        // Act
        $result = $route->getMappingVersionOrFail();

        // Assert
        $this->assertFalse($result->relationLoaded('dungeon'));
        $this->assertFalse($route->relationLoaded('dungeon'));
    }
}
