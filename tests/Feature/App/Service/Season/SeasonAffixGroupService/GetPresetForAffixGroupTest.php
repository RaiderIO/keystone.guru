<?php

namespace Tests\Feature\App\Service\Season\SeasonAffixGroupService;

use App\Models\AffixGroup\AffixGroup;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('SeasonAffixGroupService')]
#[Group('GetPresetForAffixGroup')]
#[Group(Tier::FULL)]
final class GetPresetForAffixGroupTest extends PublicTestCase
{
    /**
     * @param array<int, int> $expectedPresets The preset of each of the season's affix groups, in order.
     *
     * @throws Exception
     */
    #[Test]
    #[DataProvider('getPresetForAffixGroup_givenSeededSeason_provider')]
    public function getPresetForAffixGroup_givenSeededSeason_returnsThePresetOfEachAffixGroup(int $seasonId, array $expectedPresets): void
    {
        // Arrange
        $service = app(SeasonAffixGroupServiceInterface::class);
        $season  = Season::with('affixGroups')->findOrFail($seasonId);
        $region  = GameServerRegion::getDefaultRegion();

        // Act
        $presets = $season->affixGroups
            ->map(static fn(AffixGroup $affixGroup) => $service->getPresetForAffixGroup($season, $affixGroup, $region))
            ->all();

        // Assert
        $this->assertSame($expectedPresets, $presets);
    }

    /**
     * @return array<string, array{int, array<int, int>}>
     */
    public static function getPresetForAffixGroup_givenSeededSeason_provider(): array
    {
        return [
            'three presets, starting at the first affix group' => [Season::SEASON_BFA_S1, [1, 2, 3, 1, 2, 3, 1, 2, 3, 1, 2, 3]],
            'two presets, starting at the fifth affix group'   => [Season::SEASON_SL_S2, [1, 2, 1, 2, 1, 2, 1, 2, 1, 2, 1, 2]],
            'no presets'                                       => [Season::SEASON_MIDNIGHT_S2, [0, 0, 0, 0, 0, 0, 0, 0]],
        ];
    }
}
