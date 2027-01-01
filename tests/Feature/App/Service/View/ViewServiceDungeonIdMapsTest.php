<?php

namespace Tests\Feature\App\Service\View;

use App\Models\GameVersion\GameVersion;
use App\Service\View\ViewServiceInterface;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('ViewService')]
#[Group(Tier::FULL)]
final class ViewServiceDungeonIdMapsTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesSeason;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        // cachedGlobal() keeps its values in a file store that outlives a test
        Cache::store('tmp_file')->flush();
        $this->beforeApplicationDestroyed(static fn() => Cache::store('tmp_file')->flush());
    }

    #[Test]
    public function getGameVersionIdsByDungeonId_givenDungeonWithTwoVersionsForAGameVersion_returnsEachGameVersionOnce(): void
    {
        // Arrange
        $dungeon         = $this->createDungeon();
        $unmappedDungeon = $this->createDungeon(withMappingVersion: false);
        $classicEra      = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $defaultId       = $dungeon->mappingVersions()->sole()->game_version_id;
        $this->createMappingVersionForGameVersion($dungeon, $classicEra);
        $this->createMappingVersionForGameVersion($dungeon, $classicEra);

        // Act
        $gameVersionIdsByDungeonId = app(ViewServiceInterface::class)->getGameVersionIdsByDungeonId();

        // Assert
        $this->assertEqualsCanonicalizing([$defaultId, $classicEra->id], $gameVersionIdsByDungeonId->get($dungeon->id));
        $this->assertFalse($gameVersionIdsByDungeonId->has($unmappedDungeon->id));
    }

    #[Test]
    public function getDungeonIdsBySeasonId_givenSeason_returnsItsDungeonsInTheOrderTheyWereAdded(): void
    {
        // Arrange
        $firstDungeon  = $this->createDungeon();
        $secondDungeon = $this->createDungeon();
        $season        = $this->createSeason([], [$secondDungeon->id, $firstDungeon->id]);

        // Act
        $dungeonIdsBySeasonId = app(ViewServiceInterface::class)->getDungeonIdsBySeasonId();

        // Assert
        $this->assertSame([$secondDungeon->id, $firstDungeon->id], $dungeonIdsBySeasonId->get($season->id));
    }
}
