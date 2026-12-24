<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\PublishedState;
use App\Service\DungeonRoute\DiscoverServiceInterface;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use App\Service\Expansion\ExpansionServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('AjaxDungeonRoute')]
#[Group('Discover')]
#[Group(Tier::FULL)]
final class AjaxDungeonRouteControllerSearchCategoryTest extends PublicTestCase
{
    #[Test]
    public function htmlsearchcategory_givenPopularWithDungeon_returnsTheDungeonsPublishedRoutes(): void
    {
        // Arrange
        [$dungeon, $otherDungeon] = $this->getCurrentExpansionDungeons();
        $routes                   = [];

        try {
            $routes[] = $dungeonRoute = $this->createRoute($dungeon, ['popularity' => 1_000_000_000]);
            $routes[] = $otherDungeonRoute = $this->createRoute($otherDungeon, ['popularity' => 1_500_000_000]);
            $routes[] = $unpublished = $this->createRoute($dungeon, [
                'popularity'         => 1_500_000_000,
                'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            ]);
            $this->bindUncachedServices();

            // Act
            $response = $this->getAjax(sprintf('/ajax/search/popular?dungeon=%d&offset=0&limit=20', $dungeon->id));

            // Assert
            $response->assertOk();
            $response->assertSee($dungeonRoute->public_key);
            $response->assertDontSee($otherDungeonRoute->public_key);
            $response->assertDontSee($unpublished->public_key);
        } finally {
            $this->deleteRoutes($routes);
        }
    }

    #[Test]
    public function htmlsearchcategory_givenPopularWithoutDungeon_returnsPublishedRoutesOfEveryDungeon(): void
    {
        // Arrange
        [$dungeon, $otherDungeon] = $this->getCurrentExpansionDungeons();
        $routes                   = [];

        try {
            $routes[] = $dungeonRoute = $this->createRoute($dungeon, ['popularity' => 1_000_000_000]);
            $routes[] = $otherDungeonRoute = $this->createRoute($otherDungeon, ['popularity' => 1_000_000_000]);
            $routes[] = $unpublished = $this->createRoute($dungeon, [
                'popularity'         => 1_500_000_000,
                'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            ]);
            $this->bindUncachedServices();

            // Act
            $response = $this->getAjax('/ajax/search/popular?offset=0&limit=20');

            // Assert
            $response->assertOk();
            $response->assertSee($dungeonRoute->public_key);
            $response->assertSee($otherDungeonRoute->public_key);
            $response->assertDontSee($unpublished->public_key);
        } finally {
            $this->deleteRoutes($routes);
        }
    }

    #[Test]
    public function htmlsearchcategory_givenNewWithDungeon_returnsTheDungeonsLiveRoutes(): void
    {
        // Arrange
        [$dungeon, $otherDungeon] = $this->getCurrentExpansionDungeons();
        $routes                   = [];

        try {
            $routes[] = $dungeonRoute = $this->createRoute($dungeon, ['published_at' => Carbon::now()->addYears(1)]);
            $routes[] = $otherDungeonRoute = $this->createRoute($otherDungeon, ['published_at' => Carbon::now()->addYears(2)]);
            $routes[] = $expiring = $this->createRoute($dungeon, [
                'published_at' => Carbon::now()->addYears(2),
                'expires_at'   => Carbon::now()->addDay(),
            ]);
            $this->bindUncachedServices();

            // Act
            $response = $this->getAjax(sprintf('/ajax/search/new?dungeon=%d&offset=0&limit=20', $dungeon->id));

            // Assert
            $response->assertOk();
            $response->assertSee($dungeonRoute->public_key);
            $response->assertDontSee($otherDungeonRoute->public_key);
            $response->assertDontSee($expiring->public_key);
        } finally {
            $this->deleteRoutes($routes);
        }
    }

    #[Test]
    public function htmlsearchcategory_givenNewWithoutDungeon_returnsLiveRoutesOfEveryDungeon(): void
    {
        // Arrange
        [$dungeon, $otherDungeon] = $this->getCurrentExpansionDungeons();
        $routes                   = [];

        try {
            $routes[] = $dungeonRoute = $this->createRoute($dungeon, ['published_at' => Carbon::now()->addYears(1)]);
            $routes[] = $otherDungeonRoute = $this->createRoute($otherDungeon, ['published_at' => Carbon::now()->addYears(1)]);
            $routes[] = $expiring = $this->createRoute($dungeon, [
                'published_at' => Carbon::now()->addYears(2),
                'expires_at'   => Carbon::now()->addDay(),
            ]);
            $this->bindUncachedServices();

            // Act
            $response = $this->getAjax('/ajax/search/new?offset=0&limit=20');

            // Assert
            $response->assertOk();
            $response->assertSee($dungeonRoute->public_key);
            $response->assertSee($otherDungeonRoute->public_key);
            $response->assertDontSee($expiring->public_key);
        } finally {
            $this->deleteRoutes($routes);
        }
    }

    #[Test]
    public function htmlsearchcategory_givenOffsetPastTheLastRoute_returnsNoContent(): void
    {
        // Arrange
        [$dungeon] = $this->getCurrentExpansionDungeons();
        $routes    = [];

        try {
            $routes[] = $dungeonRoute = $this->createRoute($dungeon, ['published_at' => Carbon::now()->addYears(1)]);
            $this->bindUncachedServices();
            $firstPage = $this->getAjax(sprintf('/ajax/search/new?dungeon=%d&offset=0&limit=20', $dungeon->id));

            // Act
            $response = $this->getAjax(sprintf('/ajax/search/new?dungeon=%d&offset=1000000&limit=20', $dungeon->id));

            // Assert
            $firstPage->assertOk();
            $firstPage->assertSee($dungeonRoute->public_key);
            $response->assertNoContent();
        } finally {
            $this->deleteRoutes($routes);
        }
    }

    #[Test]
    public function htmlsearchcategory_givenUnknownCategory_returnsNoContent(): void
    {
        // Arrange
        $this->bindUncachedServices();

        // Act
        $response = $this->getAjax('/ajax/search/not-a-category?offset=0&limit=20');

        // Assert
        $response->assertNoContent();
    }

    /**
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function getAjax(string $uri): TestResponse
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get($uri);
    }

    private function bindUncachedServices(): void
    {
        app()->instance(DiscoverServiceInterface::class, app(DiscoverServiceInterface::class)->withCache(false));
        $this->mock(ThumbnailServiceInterface::class, static function (MockInterface $mock) {
            $mock->shouldReceive('dungeonRoutesDisplayed')->andReturn(false);
        });
    }

    /**
     * Two active, mapped dungeons of the expansion the endpoint falls back to without an `expansion` parameter.
     *
     * @return array{Dungeon, Dungeon}
     */
    private function getCurrentExpansionDungeons(): array
    {
        $expansion = app(ExpansionServiceInterface::class)->getCurrentExpansion(GameServerRegion::getDefaultRegion());

        $dungeons = Dungeon::query()
            ->active()
            ->where('expansion_id', $expansion->id)
            ->get()
            ->filter(static fn(Dungeon $dungeon) => $dungeon->getCurrentMappingVersion(null, null) !== null)
            ->values();
        $this->assertGreaterThanOrEqual(2, $dungeons->count(), 'Expected two active, mapped dungeons in the current expansion');

        return [$dungeons->firstOrFail(), $dungeons->skip(1)->firstOrFail()];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createRoute(Dungeon $dungeon, array $attributes): DungeonRoute
    {
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);

        return DungeonRoute::factory()->create(array_merge([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'team_id'            => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'teeming'            => false,
            'enemy_forces'       => $mappingVersion->enemy_forces_required,
            'expires_at'         => null,
            'published_at'       => Carbon::now(),
        ], $attributes));
    }

    /**
     * @param array<int, DungeonRoute> $routes
     */
    private function deleteRoutes(array $routes): void
    {
        foreach ($routes as $route) {
            $route->delete();
        }
    }
}
