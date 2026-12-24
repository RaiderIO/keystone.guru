<?php

namespace Tests\Feature\Console\Commands\DungeonRoute;

use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\KillZone\KillZone;
use App\Models\User;
use App\Service\DungeonRoute\TestDungeonRouteGeneratorServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Attributes\SlowTest;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('DungeonRoute')]
#[SlowTest]
#[Group(Tier::FULL)]
final class GenerateTestRoutesTest extends PublicTestCase
{
    use ProvidesDungeon;

    /** Has a walk graph and few enemies: planning a route takes seconds on the larger dungeons */
    private const DungeonKey SMALL_WALK_GRAPH_DUNGEON = DungeonKey::KINGS_REST;

    /** Plans a route in a fraction of the time, for a test that only needs routes to exist */
    private const DungeonKey DUNGEON_WITHOUT_WALK_GRAPH = DungeonKey::GRIMRAIL_DEPOT;

    private int $maxDungeonRouteIdBefore;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.type' => 'local']);
        $this->be(User::findOrFail(1));
        $this->maxDungeonRouteIdBefore = (int)DungeonRoute::query()->max('id');
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            DungeonRoute::query()->where('id', '>', $this->maxDungeonRouteIdBefore)->get()->each->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function handle_givenDungeonAndCount_generatesThatManyRoutes(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->where('key', self::DUNGEON_WITHOUT_WALK_GRAPH->value)->firstOrFail();

        // Act
        $this->artisan('dungeonroute:generatetest', ['--dungeon' => [$dungeon->key], '--count' => 2])
            ->assertSuccessful();

        // Assert
        $this->assertSame(2, DungeonRoute::query()
            ->where('id', '>', $this->maxDungeonRouteIdBefore)
            ->where('dungeon_id', $dungeon->id)
            ->count());
    }

    #[Test]
    public function handle_givenTheSameSeedTwice_generatesTheSameRouteTwice(): void
    {
        // Arrange
        $options = ['--dungeon' => [self::SMALL_WALK_GRAPH_DUNGEON->value], '--count' => 1, '--key-level' => 12];

        // Act
        $this->artisan('dungeonroute:generatetest', [...$options, '--seed' => 7])->assertSuccessful();
        $this->artisan('dungeonroute:generatetest', [...$options, '--seed' => 7])->assertSuccessful();
        $this->artisan('dungeonroute:generatetest', [...$options, '--seed' => 8])->assertSuccessful();

        // Assert
        $pulls = DungeonRoute::query()
            ->where('id', '>', $this->maxDungeonRouteIdBefore)
            ->orderBy('id')
            ->get()
            ->map(fn(DungeonRoute $dungeonRoute) => $this->getPulledEnemyIds($dungeonRoute))
            ->all();
        $this->assertCount(3, $pulls);
        $this->assertSame($pulls[0], $pulls[1], 'The same seed plans the same pulls');
        $this->assertNotSame($pulls[0], $pulls[2], 'Another seed plans other pulls');
    }

    #[Test]
    public function handle_givenDungeon_printsTheStatisticsOfEachRoute(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->where('key', self::SMALL_WALK_GRAPH_DUNGEON->value)->firstOrFail();

        // Act
        $result = $this->artisan('dungeonroute:generatetest', ['--dungeon' => [$dungeon->key], '--count' => 1, '--seed' => 7]);

        // Assert
        $result->expectsOutputToContain('Aggro violations')->expectsOutputToContain('Floor switches')->assertSuccessful();
        $result->run();
        $this->assertTrue(DungeonRoute::query()->where('id', '>', $this->maxDungeonRouteIdBefore)->exists());
    }

    #[Test]
    public function handle_givenSeedThatIsNotAnInteger_failsNamingItWithoutCreatingRoutes(): void
    {
        // Arrange
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        // Act
        $result = $this->artisan('dungeonroute:generatetest', ['--dungeon' => [$dungeon->key], '--count' => 1, '--seed' => '7abc']);

        // Assert
        $result->expectsOutputToContain('--seed must be an integer, got 7abc.')->assertFailed();
        $result->run();
        $this->assertFalse(DungeonRoute::query()->where('id', '>', $this->maxDungeonRouteIdBefore)->exists());
    }

    #[Test]
    public function handle_givenCountAboveMax_failsWithoutCreatingRoutes(): void
    {
        // Arrange
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        // Act
        $this->artisan('dungeonroute:generatetest', [
            '--dungeon' => [$dungeon->key],
            '--count'   => TestDungeonRouteGeneratorServiceInterface::MAX_ROUTES_PER_DUNGEON + 1,
        ])->assertFailed();

        // Assert
        $this->assertFalse(DungeonRoute::query()->where('id', '>', $this->maxDungeonRouteIdBefore)->exists());
    }

    #[Test]
    public function handle_givenNoDungeonOrSeason_fails(): void
    {
        // Arrange

        // Act
        $result = $this->artisan('dungeonroute:generatetest');

        // Assert
        $result->assertFailed();
    }

    #[Test]
    public function handle_givenUnknownAuthor_failsNamingItWithoutCreatingRoutes(): void
    {
        // Arrange
        $dungeon         = $this->getDungeonWithCurrentMappingVersionWithEnemies();
        $unknownAuthorId = (int)User::query()->max('id') + 1;

        // Act
        $result = $this->artisan('dungeonroute:generatetest', [
            '--dungeon' => [$dungeon->key],
            '--count'   => 1,
            '--author'  => (string)$unknownAuthorId,
        ]);

        // Assert
        $result->expectsOutputToContain(sprintf('No user with id %d.', $unknownAuthorId))->assertFailed();
        $result->run();
        $this->assertFalse(DungeonRoute::query()->where('id', '>', $this->maxDungeonRouteIdBefore)->exists());
    }

    #[Test]
    public function handle_givenAuthorWithTrailingNonDigits_failsNamingItWithoutCreatingRoutes(): void
    {
        // Arrange - an integer cast would read this as user 1, the seeded admin
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        // Act
        $result = $this->artisan('dungeonroute:generatetest', [
            '--dungeon' => [$dungeon->key],
            '--count'   => 1,
            '--author'  => '1abc',
        ]);

        // Assert
        $result->expectsOutputToContain('No user with id 1abc.')->assertFailed();
        $result->run();
        $this->assertFalse(DungeonRoute::query()->where('id', '>', $this->maxDungeonRouteIdBefore)->exists());
    }

    #[Test]
    public function handle_givenUnknownPublishedState_failsNamingItWithoutCreatingRoutes(): void
    {
        // Arrange
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        // Act
        $result = $this->artisan('dungeonroute:generatetest', [
            '--dungeon'         => [$dungeon->key],
            '--count'           => 1,
            '--published-state' => 'not_a_published_state',
        ]);

        // Assert
        $result->expectsOutputToContain('Unknown published state not_a_published_state.')->assertFailed();
        $result->run();
        $this->assertFalse(DungeonRoute::query()->where('id', '>', $this->maxDungeonRouteIdBefore)->exists());
    }

    #[Test]
    public function handle_givenDeleteWithAuthor_deletesOnlyThatAuthorsGeneratedRoutes(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->where('key', self::DUNGEON_WITHOUT_WALK_GRAPH->value)->firstOrFail();
        $author  = null;

        try {
            $author = User::factory()->create();
            $this->artisan('dungeonroute:generatetest', ['--dungeon' => [$dungeon->key], '--count' => 2, '--author' => $author->id])->assertSuccessful();
            $this->artisan('dungeonroute:generatetest', ['--dungeon' => [$dungeon->key], '--count' => 1])->assertSuccessful();

            // Act
            $this->artisan('dungeonroute:generatetest', ['--delete' => true, '--author' => $author->id])->assertSuccessful();

            // Assert
            $service = app(TestDungeonRouteGeneratorServiceInterface::class);
            $this->assertSame(0, $service->countGenerated($author));
            $this->assertSame(1, DungeonRoute::query()->where('id', '>', $this->maxDungeonRouteIdBefore)->where('author_id', 1)->count(), 'Another author\'s generated route must survive');
        } finally {
            DungeonRoute::query()->where('id', '>', $this->maxDungeonRouteIdBefore)->get()->each->delete();
            $author?->delete();
        }
    }

    /**
     * @return array<int, array<int, int>> the enemy ids of each pull, in pull order
     */
    private function getPulledEnemyIds(DungeonRoute $dungeonRoute): array
    {
        return KillZone::query()
            ->with('killZoneEnemies')
            ->where('dungeon_route_id', $dungeonRoute->id)
            ->orderBy('index')
            ->get()
            ->map(static fn(KillZone $killZone) => $killZone->killZoneEnemies->map(static fn($killZoneEnemy) => (int)$killZoneEnemy->enemy_id)->sort()->values()->all())
            ->all();
    }
}
