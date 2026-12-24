<?php

namespace Tests\Feature\Controller\DungeonRoute;

use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\GameVersion\GameVersion;
use App\Models\Season;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Teapot\StatusCode;
use Tests\Fixtures\Traits\CreatesExpansion;
use Tests\Fixtures\Traits\CreatesNpclessCombatLogDungeon;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class DungeonRouteDiscoverInactiveContentTest extends PublicTestCase
{
    use CreatesExpansion;
    use CreatesNpclessCombatLogDungeon;
    use CreatesSeason;

    #[Test]
    public function discoverExpansion_givenInactiveExpansion_returnsNotFound(): void
    {
        // Arrange - an expansion of our own; the seed promises active expansions, not a retired one
        $expansion = $this->createExpansion(['active' => false]);

        // Act
        $response = $this->get(route('dungeonroutes.expansion', ['expansion' => $expansion]));

        // Assert
        $response->assertStatus(StatusCode::NOT_FOUND);
    }

    #[Test]
    public function discoverExpansion_givenActiveExpansion_returnsOk(): void
    {
        // Arrange - the counterpart, so the 404 above cannot be passing for an unrelated reason
        /** @var Expansion $expansion */
        $expansion = Expansion::where('active', 1)->firstOrFail();

        // Act
        $response = $this->get(route('dungeonroutes.expansion', ['expansion' => $expansion]));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function discoverDungeon_givenInactiveDungeon_returnsNotFound(): void
    {
        // Arrange
        /** @var GameVersion $gameVersion */
        $gameVersion = GameVersion::where('active', 1)->firstOrFail();
        $dungeon     = null;

        try {
            $dungeon = $this->createDungeonWithoutNpcs(4575001, 'test_inactive_dungeon_discover');

            // Act
            $response = $this->get(route('dungeonroutes.discoverdungeon', [
                'gameVersion' => $gameVersion,
                'dungeon'     => $dungeon,
            ]));

            // Assert
            $response->assertStatus(StatusCode::NOT_FOUND);
        } finally {
            $this->deleteDungeon($dungeon);
        }
    }

    #[Test]
    public function discoverSeason_givenUnknownSeasonIndex_returnsNotFound(): void
    {
        // Arrange
        /** @var GameVersion $gameVersion */
        $gameVersion = GameVersion::where('active', 1)->where('has_seasons', 1)->firstOrFail();

        // Act
        $response = $this->get(route('dungeonroutes.season', [
            'gameVersion' => $gameVersion,
            'season'      => 9999,
        ]));

        // Assert
        $response->assertStatus(StatusCode::NOT_FOUND);
    }

    #[Test]
    #[DataProvider('gameVersionPageProvider')]
    public function discoverGameVersionPage_givenInactiveGameVersion_returnsNotFound(string $routeName): void
    {
        // Arrange
        $gameVersion = $this->findInactiveGameVersion();

        // Act
        $response = $this->get(route($routeName, ['gameVersion' => $gameVersion]));

        // Assert
        $response->assertNotFound();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function gameVersionPageProvider(): array
    {
        return [
            'game version' => ['dungeonroutes.gameVersion'],
            'popular'      => ['dungeonroutes.popular'],
            'new'          => ['dungeonroutes.new'],
        ];
    }

    #[Test]
    #[DataProvider('dungeonPageProvider')]
    public function discoverDungeonPage_givenInactiveGameVersion_returnsNotFound(string $routeName): void
    {
        // Arrange
        $gameVersion = $this->findInactiveGameVersion();
        $dungeon     = Dungeon::query()->active()->firstOrFail();

        // Act
        $response = $this->get(route($routeName, ['gameVersion' => $gameVersion, 'dungeon' => $dungeon]));

        // Assert
        $response->assertNotFound();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function dungeonPageProvider(): array
    {
        return [
            'dungeon' => ['dungeonroutes.discoverdungeon'],
            'popular' => ['dungeonroutes.discoverdungeon.popular'],
            'new'     => ['dungeonroutes.discoverdungeon.new'],
        ];
    }

    #[Test]
    #[DataProvider('seasonPageProvider')]
    public function discoverSeasonPage_givenInactiveGameVersionWithSeasons_returnsNotFound(string $routeName): void
    {
        // Arrange - no seeded game version is both inactive and seasonal, so one of them briefly is
        $gameVersion = $this->findInactiveGameVersion();
        $season      = $this->createSeason(['expansion_id' => $gameVersion->expansion_id]);

        try {
            DB::table('game_versions')->where('id', $gameVersion->id)->update(['has_seasons' => 1]);

            // Act
            $response = $this->get(route($routeName, ['gameVersion' => $gameVersion, 'season' => $season->index]));

            // Assert
            $response->assertNotFound();
        } finally {
            DB::table('game_versions')->where('id', $gameVersion->id)->update(['has_seasons' => $gameVersion->has_seasons]);
        }
    }

    #[Test]
    #[DataProvider('seasonPageProvider')]
    public function discoverSeasonPage_givenSeasonTheViewerMayNotSee_returnsNotFound(string $routeName): void
    {
        // Arrange - a seeded season of an inactive expansion is never reachable through a game version, so the
        // season policy itself denies
        $gameVersion = GameVersion::query()->where('active', 1)->where('has_seasons', 1)->firstOrFail();
        $season      = Season::query()->where('expansion_id', $gameVersion->expansion_id)->firstOrFail();
        Gate::before(static fn(?User $user, string $ability, array $arguments): ?Response => $ability === 'view' && ($arguments[0] ?? null) === Season::class
            ? Response::denyAsNotFound()
            : null);

        // Act
        $response = $this->get(route($routeName, ['gameVersion' => $gameVersion, 'season' => $season->index]));

        // Assert
        $response->assertNotFound();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function seasonPageProvider(): array
    {
        return [
            'season'  => ['dungeonroutes.season'],
            'popular' => ['dungeonroutes.season.popular'],
            'new'     => ['dungeonroutes.season.new'],
        ];
    }

    /**
     * An inactive game version that is not retired: a retired one redirects before any page sees it.
     */
    private function findInactiveGameVersion(): GameVersion
    {
        return GameVersion::query()
            ->where('active', 0)
            ->whereNull('retired_into_game_version_id')
            ->firstOrFail();
    }
}
