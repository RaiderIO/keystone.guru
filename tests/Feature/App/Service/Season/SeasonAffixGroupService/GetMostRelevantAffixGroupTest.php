<?php

namespace Tests\Feature\App\Service\Season\SeasonAffixGroupService;

use App\Models\AffixGroup\AffixGroup;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Season\SeasonAffixGroupService;
use App\Service\Season\SeasonServiceInterface;
use Exception;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('SeasonAffixGroupService')]
#[Group('GetMostRelevantAffixGroup')]
final class GetMostRelevantAffixGroupTest extends PublicTestCase
{
    /**
     * @param list<int> $routeAffixGroupIds
     *
     * @throws Exception
     */
    #[Test]
    #[DataProvider('getMostRelevantAffixGroup_givenAffixGroupsOfTheRoute_returnsExpectedAffixGroup_DataProvider')]
    public function getMostRelevantAffixGroup_givenAffixGroupsOfTheRoute_returnsExpectedAffixGroup(
        array $routeAffixGroupIds,
        bool  $dungeonHasSeasons,
        bool  $hasCurrentSeason,
        ?int  $currentAffixGroupId,
        ?int  $expectedAffixGroupId,
    ): void {
        // Arrange
        $seasonService = $this->createStubPublic(SeasonServiceInterface::class);
        $seasonService->method('getCurrentSeason')->willReturn($hasCurrentSeason ? new Season() : null);

        $service = new class($seasonService, $currentAffixGroupId === null ? null : $this->affixGroup($currentAffixGroupId)) extends SeasonAffixGroupService {
            public function __construct(SeasonServiceInterface $seasonService, private readonly ?AffixGroup $currentAffixGroup)
            {
                parent::__construct($seasonService);
            }

            #[\Override]
            public function getCurrentAffixGroup(Season $season, GameServerRegion $region): ?AffixGroup
            {
                return $this->currentAffixGroup;
            }
        };

        $dungeon = $this->createStubPublic(Dungeon::class);
        $dungeon->method('hasMappingVersionWithSeasons')->willReturn($dungeonHasSeasons);

        $dungeonRoute = new DungeonRoute();
        $dungeonRoute->setRelation('dungeon', $dungeon);
        $dungeonRoute->setRelation('affixes', new EloquentCollection(array_map($this->affixGroup(...), $routeAffixGroupIds)));

        // Act
        $affixGroup = $service->getMostRelevantAffixGroup($dungeonRoute, new GameServerRegion());

        // Assert
        $this->assertSame($expectedAffixGroupId, $affixGroup?->id);
    }

    /**
     * @return array<string, array{list<int>, bool, bool, int|null, int|null}>
     */
    public static function getMostRelevantAffixGroup_givenAffixGroupsOfTheRoute_returnsExpectedAffixGroup_DataProvider(): array
    {
        return [
            'one of them is active this week'  => [[1, 2, 3], true, true, 2, 2],
            'none of them is active this week' => [[1, 2, 3], true, true, 4, 1],
            'nothing is active this week'      => [[1, 2, 3], true, true, null, 1],
            'there is no current season'       => [[1, 2, 3], true, false, 2, 1],
            'the route has none'               => [[], true, true, 2, null],
            'the dungeon is not in any season' => [[1, 2, 3], false, true, 2, null],
        ];
    }

    private function affixGroup(int $id): AffixGroup
    {
        return new AffixGroup()->forceFill(['id' => $id]);
    }
}
