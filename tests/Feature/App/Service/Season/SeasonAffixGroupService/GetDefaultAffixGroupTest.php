<?php

namespace Tests\Feature\App\Service\Season\SeasonAffixGroupService;

use App\Models\Affix;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use Exception;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('SeasonAffixGroupService')]
#[Group('GetDefaultAffixGroup')]
final class GetDefaultAffixGroupTest extends PublicTestCase
{
    /**
     * @throws Exception
     */
    #[Test]
    public function getDefaultAffixGroup_givenAWeekOfTheSeason_returnsThatWeeksAffixGroup(): void
    {
        // Arrange - a week in which the season's first affix group is not the current one
        $service = app(SeasonAffixGroupServiceInterface::class);
        $season  = Season::findOrFail(Season::SEASON_MIDNIGHT_S2);
        $region  = GameServerRegion::getDefaultRegion();
        $this->travelToWeekWhere(static fn(): bool => $service->getCurrentAffixGroup($season, $region)?->id !== $season->affixGroups->first()?->id);

        // Act
        $affixGroup = $service->getDefaultAffixGroup($season, $region);

        // Assert
        $this->assertNotNull($affixGroup);
        $this->assertSame($service->getCurrentAffixGroup($season, $region)?->id, $affixGroup->id);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getDefaultAffixGroup_givenATeemingWeek_returnsTheFirstAffixGroupWithoutTeeming(): void
    {
        // Arrange
        $service = app(SeasonAffixGroupServiceInterface::class);
        $season  = Season::findOrFail(Season::SEASON_BFA_S4);
        $region  = GameServerRegion::getDefaultRegion();
        $this->travelToWeekWhere(static fn(): bool => (bool)$service->getCurrentAffixGroup($season, $region)?->hasAffix(Affix::AFFIX_TEEMING));

        // Act
        $affixGroup = $service->getDefaultAffixGroup($season, $region);

        // Assert
        $this->assertNotNull($affixGroup);
        $this->assertFalse($affixGroup->hasAffix(Affix::AFFIX_TEEMING));
        $this->assertSame($season->getSelectableAffixGroups()->first()?->id, $affixGroup->id);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getDefaultAffixGroup_givenASeasonWithoutAffixGroups_returnsNull(): void
    {
        // Arrange
        $season = Season::findOrFail(Season::SEASON_MIDNIGHT_S2)->setRelation('affixGroups', new EloquentCollection());

        // Act
        $affixGroup = app(SeasonAffixGroupServiceInterface::class)->getDefaultAffixGroup($season, GameServerRegion::getDefaultRegion());

        // Assert
        $this->assertNull($affixGroup);
    }

    /**
     * @param callable(): bool $matches
     */
    private function travelToWeekWhere(callable $matches): void
    {
        $now = Carbon::now();
        for ($week = 0; $week < 12; $week++) {
            $this->travelTo($now->copy()->addWeeks($week));
            if ($matches()) {
                return;
            }
        }

        $this->fail('No week of the rotation matches');
    }
}
