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
#[Group('GetUpcomingSeasonForDungeon')]
final class GetUpcomingSeasonForDungeonTest extends PublicTestCase
{
    /**
     * @throws Exception
     */
    #[Test]
    public function getUpcomingSeasonForDungeon_GivenDungeonWithNoMappingVersionWithSeasons_ShouldReturnNull(): void
    {
        // Arrange
        $service = app(SeasonServiceInterface::class);

        /** @var MockObject&Dungeon $dungeon */
        $dungeon = $this->createPartialStubPublic(Dungeon::class, ['hasMappingVersionWithSeasons']);
        $dungeon->method('hasMappingVersionWithSeasons')->willReturn(false);

        // Act
        $result = $service->getUpcomingSeasonForDungeon($dungeon);

        // Assert
        $this->assertNull($result);
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function getUpcomingSeasonForDungeon_GivenDungeonWithMappingVersionWithSeasons_ShouldDelegateToRepository(): void
    {
        // Arrange
        $expectedSeason = Season::findOrFail(Season::SEASON_BFA_S4);

        /** @var MockObject&Dungeon $dungeon */
        $dungeon = $this->createPartialStubPublic(Dungeon::class, ['hasMappingVersionWithSeasons']);
        $dungeon->method('hasMappingVersionWithSeasons')->willReturn(true);

        // Use full mock (no onlyMethods — avoids unimplemented abstract methods from BaseRepositoryInterface)
        $seasonRepository = RepositoryFixtures::getSeasonRepositoryMock($this);
        $seasonRepository->expects($this->once())
            ->method('getUpcomingSeasonForDungeon')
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
        $result = $service->getUpcomingSeasonForDungeon($dungeon);
        $this->assertNotNull($result);

        // Assert
        $this->assertEquals($expectedSeason->id, $result->id);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getUpcomingSeasonForDungeon_GivenDungeonWithMappingVersionWithSeasons_WhenRepositoryReturnsNull_ShouldReturnNull(): void
    {
        // Arrange
        /** @var MockObject&Dungeon $dungeon */
        $dungeon = $this->createPartialStubPublic(Dungeon::class, ['hasMappingVersionWithSeasons']);
        $dungeon->method('hasMappingVersionWithSeasons')->willReturn(true);

        $seasonRepository = $this->createStubPublic(SeasonRepositoryInterface::class);
        $seasonRepository->method('getUpcomingSeasonForDungeon')->willReturn(null);

        /** @var MockObject&SeasonService $service */
        $service = $this->getStubBuilderPublic(SeasonService::class)
            ->setConstructorArgs([
                ServiceFixtures::getExpansionServiceMock($this),
                $seasonRepository,
            ])
            ->onlyMethods([])
            ->getStub();

        // Act
        $result = $service->getUpcomingSeasonForDungeon($dungeon);

        // Assert
        $this->assertNull($result);
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function getUpcomingSeasonForDungeon_givenDungeonWithNoMappingVersionWithSeasons_neverAsksTheRepository(): void
    {
        // Arrange
        /** @var MockObject&Dungeon $dungeon */
        $dungeon = $this->createPartialStubPublic(Dungeon::class, ['hasMappingVersionWithSeasons']);
        $dungeon->method('hasMappingVersionWithSeasons')->willReturn(false);

        $seasonRepository = RepositoryFixtures::getSeasonRepositoryMock($this);
        $seasonRepository->expects($this->never())
            ->method('getUpcomingSeasonForDungeon')
            ->willReturn(Season::findOrFail(Season::SEASON_BFA_S4));

        $service = new SeasonService(app(ExpansionService::class), $seasonRepository);

        // Act
        $result = $service->getUpcomingSeasonForDungeon($dungeon);

        // Assert
        $this->assertNull($result);
    }
}
