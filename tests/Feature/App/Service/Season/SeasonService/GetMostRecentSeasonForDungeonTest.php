<?php

namespace Tests\Feature\App\Service\Season\SeasonService;
use App\Models\Dungeon;
use App\Models\Season;
use App\Repositories\Interfaces\SeasonRepositoryInterface;
use App\Service\Expansion\ExpansionService;
use App\Service\Season\SeasonService;
use App\Service\Season\SeasonServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use Tests\Fixtures\RepositoryFixtures;
use Tests\Fixtures\ServiceFixtures;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('SeasonService')]
#[Group('GetMostRecentSeasonForDungeon')]
final class GetMostRecentSeasonForDungeonTest extends PublicTestCase
{
    /**
     * @throws Exception
     */
    #[Test]
    public function getMostRecentSeasonForDungeon_GivenDungeonWithNoMappingVersionWithSeasons_ShouldReturnNull(): void
    {
        // Arrange
        $service = app(SeasonServiceInterface::class);

        /** @var MockObject&Dungeon $dungeon */
        $dungeon = $this->createPartialStubPublic(Dungeon::class, ['hasMappingVersionWithSeasons']);
        $dungeon->method('hasMappingVersionWithSeasons')->willReturn(false);

        // Act
        $result = $service->getMostRecentSeasonForDungeon($dungeon);

        // Assert
        $this->assertNull($result);
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function getMostRecentSeasonForDungeon_GivenDungeonWithMappingVersionWithSeasons_ShouldDelegateToRepository(): void
    {
        // Arrange
        $expectedSeason = Season::findOrFail(Season::SEASON_BFA_S4);

        /** @var MockObject&Dungeon $dungeon */
        $dungeon = $this->createPartialStubPublic(Dungeon::class, ['hasMappingVersionWithSeasons']);
        $dungeon->method('hasMappingVersionWithSeasons')->willReturn(true);

        // Use full mock of repository (no onlyMethods — avoids unimplemented abstract methods from BaseRepositoryInterface)
        $seasonRepository = RepositoryFixtures::getSeasonRepositoryMock($this);
        $seasonRepository->expects($this->once())
            ->method('getMostRecentSeasonForDungeon')
            ->with($dungeon)
            ->willReturn($expectedSeason);

        /** @var MockObject&SeasonService $service */
        $service = $this->getStubBuilderPublic(SeasonService::class)
            ->setConstructorArgs([
                ServiceFixtures::getExpansionServiceMock($this),
                $seasonRepository,
            ])
            ->onlyMethods([])
            ->getStub();

        // Act
        $result = $service->getMostRecentSeasonForDungeon($dungeon);
        $this->assertNotNull($result);

        // Assert
        $this->assertEquals($expectedSeason->id, $result->id);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getMostRecentSeasonForDungeon_GivenDungeonWithMappingVersionWithSeasons_WhenRepositoryReturnsNull_ShouldReturnNull(): void
    {
        // Arrange
        /** @var MockObject&Dungeon $dungeon */
        $dungeon = $this->createPartialStubPublic(Dungeon::class, ['hasMappingVersionWithSeasons']);
        $dungeon->method('hasMappingVersionWithSeasons')->willReturn(true);

        $seasonRepository = $this->createStubPublic(SeasonRepositoryInterface::class);
        $seasonRepository->method('getMostRecentSeasonForDungeon')->willReturn(null);

        /** @var MockObject&SeasonService $service */
        $service = $this->getStubBuilderPublic(SeasonService::class)
            ->setConstructorArgs([
                ServiceFixtures::getExpansionServiceMock($this),
                $seasonRepository,
            ])
            ->onlyMethods([])
            ->getStub();

        // Act
        $result = $service->getMostRecentSeasonForDungeon($dungeon);

        // Assert
        $this->assertNull($result);
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function getMostRecentSeasonForDungeon_givenDungeonWithNoMappingVersionWithSeasons_neverAsksTheRepository(): void
    {
        // Arrange
        /** @var MockObject&Dungeon $dungeon */
        $dungeon = $this->createPartialStubPublic(Dungeon::class, ['hasMappingVersionWithSeasons']);
        $dungeon->method('hasMappingVersionWithSeasons')->willReturn(false);

        $seasonRepository = RepositoryFixtures::getSeasonRepositoryMock($this);
        $seasonRepository->expects($this->never())
            ->method('getMostRecentSeasonForDungeon')
            ->willReturn(Season::findOrFail(Season::SEASON_BFA_S4));

        $service = new SeasonService(app(ExpansionService::class), $seasonRepository);

        // Act
        $result = $service->getMostRecentSeasonForDungeon($dungeon);

        // Assert
        $this->assertNull($result);
    }
}
