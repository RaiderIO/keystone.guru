<?php

namespace Tests\Feature\App\Service\Creator\CreatorDirectoryService;

use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Service\Creator\CreatorDirectoryServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('CreatorDirectoryService')]
#[Group('GetStatsSeason')]
#[Group(Tier::FULL)]
final class GetStatsSeasonTest extends PublicTestCase
{
    #[Test]
    public function getStatsSeason_givenGameVersionWithSeasons_returnsTheCurrentSeason(): void
    {
        // Arrange
        $retail = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $this->assertTrue((bool)$retail->has_seasons, 'Fixture assumption changed - retail must have seasons.');
        $currentSeason = app(SeasonServiceInterface::class)->getCurrentSeason(GameServerRegion::getDefaultRegion());
        $this->assertNotNull($currentSeason, 'Expected a current season to be seeded.');

        // Act
        $result = app(CreatorDirectoryServiceInterface::class)->getStatsSeason($retail, GameServerRegion::getDefaultRegion());

        // Assert
        $this->assertSame($currentSeason->id, $result?->id);
    }

    #[Test]
    public function getStatsSeason_givenGameVersionWithoutSeasons_returnsNull(): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $this->assertFalse((bool)$classicEra->has_seasons, 'Fixture assumption changed - classic era must have no seasons.');
        $this->assertTrue((bool)GameVersion::getDefaultGameVersion()->has_seasons, 'Fixture assumption changed - the default game version must have seasons.');

        // Act
        $result = app(CreatorDirectoryServiceInterface::class)->getStatsSeason($classicEra, GameServerRegion::getDefaultRegion());

        // Assert
        $this->assertNull($result);
    }
}
