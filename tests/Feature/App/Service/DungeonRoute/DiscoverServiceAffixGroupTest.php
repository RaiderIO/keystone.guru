<?php

namespace Tests\Feature\App\Service\DungeonRoute;

use App\Models\AffixGroup\AffixGroup;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\PublishedState;
use App\Models\Season;
use App\Service\DungeonRoute\DiscoverServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DiscoverService')]
#[Group(Tier::FULL)]
final class DiscoverServiceAffixGroupTest extends PublicTestCase
{
    #[Test]
    public function newByAffixGroup_givenRoutesForTwoAffixGroups_returnsTheAffixGroupsPublishedRoutesNewestFirst(): void
    {
        // Arrange
        [$dungeon, $otherDungeon]  = $this->getSeasonDungeons();
        [$affixGroup, $otherGroup] = $this->getAffixGroups();
        $routes                    = [];

        try {
            $routes[] = $older = $this->createRoute($otherDungeon, [$affixGroup], ['published_at' => Carbon::now()->subDays(3)]);
            $routes[] = $newest = $this->createRoute($dungeon, [$affixGroup], ['published_at' => Carbon::now()->subDay()]);
            $routes[] = $otherAffix = $this->createRoute($dungeon, [$otherGroup], ['published_at' => Carbon::now()->subDays(2)]);
            $routes[] = $unpublished = $this->createRoute($dungeon, [$affixGroup], [
                'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
                'published_at'       => Carbon::now()->subHour(),
            ]);

            // Act
            $result = $this->discoverService($routes)->newByAffixGroup($affixGroup);

            // Assert
            $this->assertSame([$newest->id, $older->id], $result->pluck('id')->all());
            $this->assertNotContains($otherAffix->id, $result->pluck('id')->all());
            $this->assertNotContains($unpublished->id, $result->pluck('id')->all());
        } finally {
            $this->deleteRoutes($routes);
        }
    }

    #[Test]
    public function newByDungeon_givenRoutesInTwoDungeons_returnsTheDungeonsLiveRoutesNewestFirst(): void
    {
        // Arrange
        [$dungeon, $otherDungeon] = $this->getSeasonDungeons();
        [$affixGroup]             = $this->getAffixGroups();
        $routes                   = [];

        try {
            $routes[] = $older = $this->createRoute($dungeon, [$affixGroup], ['published_at' => Carbon::now()->subDays(3)]);
            $routes[] = $newest = $this->createRoute($dungeon, [$affixGroup], ['published_at' => Carbon::now()->subDay()]);
            $routes[] = $otherDungeonRoute = $this->createRoute($otherDungeon, [$affixGroup], ['published_at' => Carbon::now()->subDays(2)]);
            $routes[] = $expiring = $this->createRoute($dungeon, [$affixGroup], [
                'expires_at'   => Carbon::now()->addDay(),
                'published_at' => Carbon::now()->subHour(),
            ]);

            // Act
            $result = $this->discoverService($routes)->newByDungeon($dungeon);

            // Assert
            $this->assertSame([$newest->id, $older->id], $result->pluck('id')->all());
            $this->assertNotContains($otherDungeonRoute->id, $result->pluck('id')->all());
            $this->assertNotContains($expiring->id, $result->pluck('id')->all());
        } finally {
            $this->deleteRoutes($routes);
        }
    }

    #[Test]
    public function newByDungeonAndAffixGroup_givenRoutesAcrossDungeonsAndAffixGroups_returnsOnlyTheRoutesMatchingBoth(): void
    {
        // Arrange
        [$dungeon, $otherDungeon]  = $this->getSeasonDungeons();
        [$affixGroup, $otherGroup] = $this->getAffixGroups();
        $routes                    = [];

        try {
            $routes[] = $older = $this->createRoute($dungeon, [$affixGroup], ['published_at' => Carbon::now()->subDays(3)]);
            $routes[] = $newest = $this->createRoute($dungeon, [$otherGroup, $affixGroup], ['published_at' => Carbon::now()->subDay()]);
            $routes[] = $otherAffix = $this->createRoute($dungeon, [$otherGroup], ['published_at' => Carbon::now()->subHour()]);
            $routes[] = $otherDungeonRoute = $this->createRoute($otherDungeon, [$affixGroup], ['published_at' => Carbon::now()->subHour()]);

            // Act
            $result = $this->discoverService($routes)->newByDungeonAndAffixGroup($dungeon, $affixGroup);

            // Assert
            $this->assertSame([$newest->id, $older->id], $result->pluck('id')->all());
            $this->assertNotContains($otherAffix->id, $result->pluck('id')->all());
            $this->assertNotContains($otherDungeonRoute->id, $result->pluck('id')->all());
        } finally {
            $this->deleteRoutes($routes);
        }
    }

    #[Test]
    public function newBySeasonAndAffixGroup_givenRoutesInAndOutOfTheSeason_returnsOnlyTheSeasonsRoutesForTheAffixGroup(): void
    {
        // Arrange
        [$dungeon, $otherDungeon]  = $this->getSeasonDungeons();
        $dungeonOutsideSeason      = $this->getDungeonOutsideSeason();
        [$affixGroup, $otherGroup] = $this->getAffixGroups();
        $routes                    = [];

        try {
            $routes[] = $older = $this->createRoute($otherDungeon, [$affixGroup], ['published_at' => Carbon::now()->subDays(3)]);
            $routes[] = $newest = $this->createRoute($dungeon, [$affixGroup], ['published_at' => Carbon::now()->subDay()]);
            $routes[] = $outsideSeason = $this->createRoute($dungeonOutsideSeason, [$affixGroup], ['published_at' => Carbon::now()->subHour()]);
            $routes[] = $otherAffix = $this->createRoute($dungeon, [$otherGroup], ['published_at' => Carbon::now()->subHour()]);

            // Act
            $result = $this->discoverService($routes)->newBySeasonAndAffixGroup($this->getSeason(), $affixGroup);

            // Assert
            $this->assertSame([$newest->id, $older->id], $result->pluck('id')->all());
            $this->assertNotContains($outsideSeason->id, $result->pluck('id')->all());
            $this->assertNotContains($otherAffix->id, $result->pluck('id')->all());
        } finally {
            $this->deleteRoutes($routes);
        }
    }

    #[Test]
    public function popularByDungeonAndAffixGroup_givenRoutesTaggedWithMoreAffixGroups_returnsTheMatchingRoutesRankedByPenalisedPopularity(): void
    {
        // Arrange
        [$dungeon, $otherDungeon]  = $this->getSeasonDungeons();
        [$affixGroup, $otherGroup] = $this->getAffixGroups();
        $routes                    = [];

        try {
            // 105 * (13 - 2 affix groups) = 1155 ranks below 100 * (13 - 1 affix group) = 1200
            $routes[] = $broad = $this->createRoute($dungeon, [$affixGroup, $otherGroup], ['popularity' => 105]);
            $routes[] = $specific = $this->createRoute($dungeon, [$affixGroup], ['popularity' => 100]);
            $routes[] = $otherAffix = $this->createRoute($dungeon, [$otherGroup], ['popularity' => 1000]);
            $routes[] = $otherDungeonRoute = $this->createRoute($otherDungeon, [$affixGroup], ['popularity' => 1000]);
            $routes[] = $unpublished = $this->createRoute($dungeon, [$affixGroup], [
                'popularity'         => 1000,
                'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            ]);

            // Act
            $result = $this->discoverService($routes)->popularByDungeonAndAffixGroup($dungeon, $affixGroup);

            // Assert
            $this->assertSame([$specific->id, $broad->id], $result->pluck('id')->all());
            $this->assertNotContains($otherAffix->id, $result->pluck('id')->all());
            $this->assertNotContains($otherDungeonRoute->id, $result->pluck('id')->all());
            $this->assertNotContains($unpublished->id, $result->pluck('id')->all());
        } finally {
            $this->deleteRoutes($routes);
        }
    }

    #[Test]
    public function popularByDungeonAndAffixGroup_givenRoutesWithoutPopularity_returnsTheNewestFirst(): void
    {
        // Arrange
        [$dungeon]    = $this->getSeasonDungeons();
        [$affixGroup] = $this->getAffixGroups();
        $routes       = [];

        try {
            $routes[] = $oldest = $this->createRoute($dungeon, [$affixGroup], ['popularity' => 0]);
            $routes[] = $popular = $this->createRoute($dungeon, [$affixGroup], ['popularity' => 1]);
            $routes[] = $newest = $this->createRoute($dungeon, [$affixGroup], ['popularity' => 0]);

            // Act
            $result = $this->discoverService($routes)->popularByDungeonAndAffixGroup($dungeon, $affixGroup);

            // Assert
            $this->assertSame([$popular->id, $newest->id, $oldest->id], $result->pluck('id')->all());
        } finally {
            $this->deleteRoutes($routes);
        }
    }

    #[Test]
    public function popularGroupedByDungeonByAffixGroup_givenSeasonRoutes_returnsEverySeasonDungeonWithItsMatchingRoutes(): void
    {
        // Arrange
        $season                    = $this->getSeason();
        [$dungeon, $otherDungeon]  = $this->getSeasonDungeons();
        $dungeonOutsideSeason      = $this->getDungeonOutsideSeason();
        [$affixGroup, $otherGroup] = $this->getAffixGroups();
        $routes                    = [];

        try {
            $routes[] = $dungeonRoute = $this->createRoute($dungeon, [$affixGroup], ['popularity' => 10]);
            $routes[] = $otherDungeonRoute = $this->createRoute($otherDungeon, [$affixGroup], ['popularity' => 10]);
            $routes[] = $otherAffix = $this->createRoute($dungeon, [$otherGroup], ['popularity' => 1000]);
            $routes[] = $outsideSeason = $this->createRoute($dungeonOutsideSeason, [$affixGroup], ['popularity' => 1000]);

            // Act
            $result = $this->discoverService($routes)->withSeason($season)->popularGroupedByDungeonByAffixGroup($affixGroup);

            // Assert
            $expectedKeys = $season->dungeons()->active()->get()->map(static fn(Dungeon $seasonDungeon) => __($seasonDungeon->name))->all();
            $this->assertEqualsCanonicalizing($expectedKeys, $result->keys()->all());
            $this->assertArrayNotHasKey(__($dungeonOutsideSeason->name), $result->all());
            $this->assertSame([$dungeonRoute->id], $result->get(__($dungeon->name))->pluck('id')->all());
            $this->assertSame([$otherDungeonRoute->id], $result->get(__($otherDungeon->name))->pluck('id')->all());
            $allIds = $result->flatten()->pluck('id')->all();
            $this->assertNotContains($otherAffix->id, $allIds);
            $this->assertNotContains($outsideSeason->id, $allIds);
        } finally {
            $this->deleteRoutes($routes);
        }
    }

    /**
     * @param array<int, DungeonRoute> $routes
     */
    private function discoverService(array $routes): DiscoverServiceInterface
    {
        $routeIds = collect($routes)->pluck('id')->all();

        return app(DiscoverServiceInterface::class)
            ->withCache(false)
            ->withBuilder(static fn(Builder $builder) => $builder->whereIn('dungeon_routes.id', $routeIds));
    }

    private function getSeason(): Season
    {
        return Season::with('affixGroups')->findOrFail(Season::SEASON_MIDNIGHT_S2);
    }

    /**
     * @return array{AffixGroup, AffixGroup}
     */
    private function getAffixGroups(): array
    {
        $affixGroups = $this->getSeason()->affixGroups;
        $this->assertGreaterThanOrEqual(2, $affixGroups->count(), 'Expected the seeded season to have at least two affix groups');

        return [$affixGroups->firstOrFail(), $affixGroups->skip(1)->firstOrFail()];
    }

    /**
     * @return array{Dungeon, Dungeon}
     */
    private function getSeasonDungeons(): array
    {
        /** @var Collection<int, Dungeon> $dungeons */
        $dungeons = $this->getSeason()->dungeons()->active()->get()
            ->filter(static fn(Dungeon $dungeon) => $dungeon->getCurrentMappingVersion(null, null) !== null)
            ->values();
        $this->assertGreaterThanOrEqual(2, $dungeons->count(), 'Expected the seeded season to have two active, mapped dungeons');

        return [$dungeons->firstOrFail(), $dungeons->skip(1)->firstOrFail()];
    }

    private function getDungeonOutsideSeason(): Dungeon
    {
        $seasonDungeonIds = $this->getSeason()->dungeons()->pluck('dungeons.id');

        /** @var Dungeon|null $dungeon */
        $dungeon = Dungeon::query()
            ->active()
            ->whereNotIn('id', $seasonDungeonIds)
            ->get()
            ->first(static fn(Dungeon $dungeon) => $dungeon->getCurrentMappingVersion(null, null) !== null);
        $this->assertNotNull($dungeon, 'Expected an active, mapped dungeon outside the seeded season');

        return $dungeon;
    }

    /**
     * A route that passes every discover filter unless $attributes say otherwise.
     *
     * @param array<int, AffixGroup> $affixGroups
     * @param array<string, mixed>   $attributes
     */
    private function createRoute(Dungeon $dungeon, array $affixGroups, array $attributes = []): DungeonRoute
    {
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);

        $dungeonRoute = DungeonRoute::factory()->create(array_merge([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'season_id'          => Season::SEASON_MIDNIGHT_S2,
            'team_id'            => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'teeming'            => false,
            'enemy_forces'       => $mappingVersion->enemy_forces_required,
            'expires_at'         => null,
            'published_at'       => Carbon::now(),
        ], $attributes));

        foreach ($affixGroups as $affixGroup) {
            DungeonRouteAffixGroup::create([
                'dungeon_route_id' => $dungeonRoute->id,
                'affix_group_id'   => $affixGroup->id,
            ]);
        }

        return $dungeonRoute;
    }

    /**
     * @param array<int, DungeonRoute> $routes
     */
    private function deleteRoutes(array $routes): void
    {
        foreach ($routes as $route) {
            DungeonRouteAffixGroup::query()->where('dungeon_route_id', $route->id)->delete();
            $route->delete();
        }
    }
}
