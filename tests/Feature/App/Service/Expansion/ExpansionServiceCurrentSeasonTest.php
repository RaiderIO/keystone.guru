<?php

namespace Tests\Feature\App\Service\Expansion;

use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\User;
use App\Service\Expansion\ExpansionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('ExpansionService')]
#[Group(Tier::FULL)]
final class ExpansionServiceCurrentSeasonTest extends PublicTestCase
{
    /**
     * The Americas reset (Tuesday 15:00) comes before the European one (Wednesday 07:00), so in between a new
     * season has started in one region and not yet in the other. Both regions get the same legacy short, so a
     * cache keyed by anything but the region key hands Europe the Americas' season.
     */
    #[Test]
    public function getCurrentSeason_givenRegionsSharingLegacyShortBetweenTheirResets_cachesPerRegionKey(): void
    {
        // Arrange
        /** @var Season $season */
        $season = Season::query()->where('index', '>', 1)->orderBy('id')->firstOrFail();
        /** @var Season $previousSeason */
        $previousSeason = Season::query()
            ->where('expansion_id', $season->expansion_id)
            ->where('start', '<', $season->getRawOriginal('start'))
            ->orderByDesc('start')
            ->firstOrFail();
        $expansion = Expansion::query()->findOrFail($season->expansion_id);

        $americas = GameServerRegion::query()->findOrFail(GameServerRegion::ALL[GameServerRegion::AMERICAS]);
        $europe   = GameServerRegion::query()->findOrFail(GameServerRegion::ALL[GameServerRegion::EUROPE]);

        Carbon::setTestNow(Carbon::parse($season->getRawOriginal('start'))->addDay()->addHours(16));

        try {
            $expansionService = new ExpansionService();

            // Act
            $americasSeason = $expansionService->getCurrentSeason($expansion, $americas);
            $europeSeason   = $expansionService->getCurrentSeason($expansion, $europe);

            // Assert
            $this->assertSame($season->id, $americasSeason?->id);
            $this->assertSame($previousSeason->id, $europeSeason?->id);
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function getCurrentExpansion_givenTheDefaultRegionWhileAEuropeanUserIsLoggedIn_returnsTheDefaultRegionsExpansion(): void
    {
        // Arrange - Tuesday 2026-03-03 20:00 UTC: Midnight is out in the Americas (the default region), not in Europe
        Carbon::setTestNow(Carbon::create(2026, 3, 3, 20, 0, 0, 'UTC'));

        $europe       = GameServerRegion::query()->findOrFail(GameServerRegion::ALL[GameServerRegion::EUROPE]);
        $europeanUser = User::factory()->create(['game_server_region_id' => $europe->id]);

        try {
            $this->assertSame(Expansion::EXPANSION_TWW, new ExpansionService()->getCurrentExpansion($europe)->key);

            $this->actingAs($europeanUser);
            $expansionService = new ExpansionService();

            // Act
            $expansion = $expansionService->getCurrentExpansion(GameServerRegion::getDefaultRegion());

            // Assert
            $this->assertSame(Expansion::EXPANSION_MIDNIGHT, $expansion->key);
        } finally {
            $europeanUser->delete();
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function getCurrentExpansion_givenAnExpansionCachedByAnEarlierRequest_runsNoQuery(): void
    {
        // Arrange
        config(['keystoneguru.cache.current_expansion.enabled' => true]);
        Cache::store('tmp_file')->flush();
        $region = GameServerRegion::getDefaultRegion();

        try {
            $expectedExpansion = new ExpansionService()->getCurrentExpansion($region);
            DB::enableQueryLog();

            // Act
            $expansion = new ExpansionService()->getCurrentExpansion($region);

            // Assert
            $this->assertSame($expectedExpansion->id, $expansion->id);
            $this->assertSame([], DB::getQueryLog());
        } finally {
            Cache::store('tmp_file')->flush();
        }
    }
}
