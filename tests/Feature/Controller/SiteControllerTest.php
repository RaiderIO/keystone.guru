<?php

namespace Tests\Feature\Controller;

use App\Models\AffixGroup\AffixGroupBase;
use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Laratrust\Role;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use App\Service\DungeonRoute\DiscoverServiceInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Teapot\StatusCode;
use Tests\TestCases\PublicTestCase;

#[Group('Controller')]
final class SiteControllerTest extends PublicTestCase
{
    #[Test]
    public function index_givenGuest_returnsHomeLayout(): void
    {
        // Act
        $response = $this->get(route('home'));

        // Assert
        $response->assertOk();
        $response->assertViewIs('home.layout');
    }

    #[Test]
    public function index_givenNoWeeklyRoutes_doesNotQueryTheirDungeons(): void
    {
        // Arrange
        config(['keystoneguru.raider_io.team_id' => (int)Team::query()->max('id') + 1000]);
        $queries = [];
        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        // Act
        $response = $this->get(route('home'));

        // Assert
        $response->assertOk();
        $this->assertTrue($response->viewData('weeklyRouteDungeons')->isEmpty());
        $this->assertNotSame([], $queries);
        $this->assertSame([], array_values(array_filter($queries, static fn(string $sql): bool => str_contains($sql, '0 = 1'))));
    }

    #[Test]
    public function index_givenAuthenticatedUser_returnsHomeLayout(): void
    {
        // Arrange
        $user = User::factory()->create();

        try {
            // Act
            $response = $this->actingAs($user)->get(route('home'));

            // Assert
            $response->assertOk();
            $response->assertViewIs('home.layout');
        } finally {
            $user->delete();
        }
    }

    /**
     * Picking a dungeon in the header's context strip on the homepage previously changed the visitor's
     * context dungeon without changing anything on the page - the strip should send them to that
     * dungeon's browse-routes page instead.
     */
    #[Test]
    public function index_givenGuest_linksDungeonContextStripToDiscoverDungeon(): void
    {
        // Arrange
        $gameVersion = GameVersion::getUserOrDefaultGameVersion(null);
        $dungeon     = Dungeon::getUserOrDefaultDungeon(null);

        // Act
        $response = $this->get(route('home'));

        // Assert
        $response->assertOk();
        $response->assertSee(route('dungeonroutes.discoverdungeon', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
        ]), false);
        $response->assertDontSee(route('dungeon.changecontext', ['dungeon' => $dungeon]), false);
    }

    #[Test]
    public function changelog_givenGuest_redirectsToGithubReleases(): void
    {
        // Act
        $response = $this->get(route('misc.changelog'));

        // Assert
        $response->assertRedirect(sprintf(
            'https://github.com/%s/%s/releases',
            config('keystoneguru.github_repository_owner'),
            config('keystoneguru.github_repository'),
        ));
    }

    #[Test]
    public function timetest_givenGuest_returnsNotFound(): void
    {
        // Act
        $response = $this->get('/timetest');

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function release_givenVersion_redirectsToGithubReleaseTag(): void
    {
        // Act
        $response = $this->get(route('release.view', ['version' => 'v15.3.3']));

        // Assert
        $response->assertRedirect(sprintf(
            'https://github.com/%s/%s/releases/tag/v15.3.3',
            config('keystoneguru.github_repository_owner'),
            config('keystoneguru.github_repository'),
        ));
    }

    #[Test]
    public function index_givenWorktreeConfigured_rendersWorktreeNameInFooter(): void
    {
        // Arrange
        config(['keystoneguru.worktree' => '1234-some-worktree']);

        // Act
        $response = $this->get(route('home'));

        // Assert
        $response->assertOk();
        $response->assertSee('site-footer__worktree', false);
        $response->assertSee('1234-some-worktree');
    }

    #[Test]
    public function index_givenNoWorktreeConfigured_doesNotRenderWorktreeFooterElement(): void
    {
        // Arrange
        config(['keystoneguru.worktree' => null]);

        // Act
        $response = $this->get(route('home'));

        // Assert
        $response->assertOk();
        $response->assertDontSee('site-footer__worktree');
    }

    #[Test]
    public function status_givenHealthyDependencies_returnsOkForEveryCheck(): void
    {
        // Act
        $response = $this->get(route('misc.status'));

        // Assert
        $response->assertOk();
        $response->assertSee('Database: OK', false);
        $response->assertSee('Redis: OK', false);
        $response->assertSee('Disk: OK', false);
    }

    #[Test]
    public function status_givenRedisFailure_rendersGenericMessageWithoutExceptionText(): void
    {
        // Arrange
        $exceptionMessage = 'redis://user:hunter2@redis.internal:6379';
        Redis::shouldReceive('connection')->andThrow(new RuntimeException($exceptionMessage));

        // Act
        $response = $this->get(route('misc.status'));

        // Assert
        $response->assertStatus(StatusCode::SERVICE_UNAVAILABLE);
        $response->assertSee(__('view_misc.status.check_failed'));
        $response->assertDontSee($exceptionMessage);
        $response->assertDontSee('hunter2');
    }

    #[Test]
    public function benchmark_givenAdmin_returnsNotFound(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->assertTrue($admin->hasRole(Role::ROLE_ADMIN), 'User id=1 must be admin (seed the DB).');

        // Act
        $response = $this->actingAs($admin)->get('/benchmark');

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function embedExplore_givenNoParameters_rendersIframeOnRequestedFloor(): void
    {
        // Arrange
        $gameVersion = GameVersion::getUserOrDefaultGameVersion(null);
        $dungeon     = Dungeon::getUserOrDefaultDungeon(null);

        // Act
        $response = $this->get(route('misc.embed.explore', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
        ]));

        // Assert
        $response->assertOk();
        $response->assertSee('id="ksg_iframe"', false);
        $response->assertSee(route('dungeon.explore.gameversion.embed.floor', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
            'floorIndex'  => '1',
        ]));
    }

    #[Test]
    public function embedExplore_givenFloorIndexAndParameters_passesBothToIframe(): void
    {
        // Arrange
        $gameVersion = GameVersion::getUserOrDefaultGameVersion(null);
        $dungeon     = Dungeon::getUserOrDefaultDungeon(null);

        // Act
        $response = $this->get(route('misc.embed.explore.floor', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
            'floorIndex'  => '2',
            'showSidebar' => '0',
        ]));

        // Assert
        $response->assertOk();
        $response->assertSee(route('dungeon.explore.gameversion.embed.floor', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
            'floorIndex'  => '2',
            'showSidebar' => '0',
        ]));
    }

    /**
     * The explore embed shows no heatmap, so it has nothing a specialization filter could apply to.
     */
    #[Test]
    public function embedExplore_givenGuest_rendersNoSpecializationFilter(): void
    {
        // Arrange
        $gameVersion = GameVersion::getUserOrDefaultGameVersion(null);
        $dungeon     = Dungeon::getUserOrDefaultDungeon(null);

        // Act
        $response = $this->get(route('misc.embed.explore', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
        ]));

        // Assert
        $response->assertOk();
        $response->assertSee('id="ksg_iframe"', false);
        $response->assertDontSee('filter_specializations');
    }

    #[Test]
    public function embedHeatmap_givenNoParameters_rendersIframeOnRequestedFloorAndSpecializationFilter(): void
    {
        // Arrange
        $gameVersion = GameVersion::getUserOrDefaultGameVersion(null);
        $dungeon     = Dungeon::getUserOrDefaultDungeon(null);

        // Act
        $response = $this->get(route('misc.embed.heatmap', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
        ]));

        // Assert
        $response->assertOk();
        $response->assertSee('id="ksg_iframe"', false);
        $response->assertSee(route('dungeon.heatmap.gameversion.embed.floor', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
            'floorIndex'  => '1',
        ]));
        $response->assertSee('<select id="filter_specializations"', false);
    }

    #[Test]
    public function embedHeatmap_givenFloorIndexAndParameters_passesBothToIframe(): void
    {
        // Arrange
        $gameVersion = GameVersion::getUserOrDefaultGameVersion(null);
        $dungeon     = Dungeon::getUserOrDefaultDungeon(null);

        // Act
        $response = $this->get(route('misc.embed.heatmap.floor', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
            'floorIndex'  => '2',
            'showSidebar' => '0',
        ]));

        // Assert
        $response->assertOk();
        $response->assertSee(route('dungeon.heatmap.gameversion.embed.floor', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
            'floorIndex'  => '2',
            'showSidebar' => '0',
        ]));
    }

    #[Test]
    public function affixes_givenGuest_rendersOneRowPerDisplayedAffixGroup(): void
    {
        // Arrange
        $this->actingAsGuest();
        $expectedRowCount = app(SeasonAffixGroupServiceInterface::class)->getDisplayedAffixGroups(GameServerRegion::getUserOrDefaultRegion(null), 0)->count();

        // Act
        $response = $this->get(route('misc.affixes'));

        // Assert
        $response->assertOk();
        $this->assertGreaterThan(0, $expectedRowCount);
        $this->assertSame($expectedRowCount, substr_count($response->content(), '<td class="first_column'));
    }

    #[Test]
    public function affixes_givenUserWithTimezone_rendersStartDateHeaderInThatTimezone(): void
    {
        // Arrange
        $user = User::factory()->create(['timezone' => 'Pacific/Chatham']);
        $this->actingAs($user);

        try {
            // Act
            $response = $this->get(route('misc.affixes'));

            // Assert
            $response->assertOk();
            $response->assertSee(sprintf(__('view_misc.affixes.start_date'), 'Pacific/Chatham'));
        } finally {
            $user->delete();
        }
    }

    #[Test]
    #[DataProvider('affixes_givenNonEnglishLocale_rendersRegionNameInThatLocaleOrEnglish_dataProvider')]
    public function affixes_givenNonEnglishLocale_rendersRegionNameInThatLocaleOrEnglish(?string $germanRegionName, bool $expectsEnglish): void
    {
        // Arrange
        $this->actingAsGuest();
        $region      = GameServerRegion::getUserOrDefaultRegion(null);
        $englishName = __($region->name, [], 'en_US');
        $this->assertIsString($englishName);
        // Loads the whole group first: addLines() on a group that was never loaded would stand in for all of it
        __($region->name, [], 'de_DE_ai');
        if ($germanRegionName !== null) {
            app('translator')->addLines([$region->name => $germanRegionName], 'de_DE_ai');
        }
        $expectedName = $expectsEnglish ? $englishName : $germanRegionName;

        // Act
        $response = $this->get(route('misc.affixes', ['lang' => 'de_DE_ai']));

        // Assert
        $response->assertOk();
        $header = __('view_misc.affixes.header', [], 'de_DE_ai');
        $this->assertIsString($header);
        $response->assertSee(sprintf($header, $expectedName));
    }

    /**
     * @return array<string, array{string|null, bool}>
     */
    public static function affixes_givenNonEnglishLocale_rendersRegionNameInThatLocaleOrEnglish_dataProvider(): array
    {
        return [
            'translated'   => ['Testregion Amerika', false],
            'untranslated' => ['', true],
        ];
    }

    /**
     * Midnight S2 starts on the Americas' Tuesday reset and on Europe's Wednesday reset, so in between a European
     * visitor is still in Midnight S1.
     */
    #[Test]
    public function index_givenEuropeanUserBetweenTheAmericasAndEuropeSeasonStarts_showsEuropesCurrentSeason(): void
    {
        // Arrange - Tuesday 2026-08-18 20:00 UTC
        $this->travelTo(Carbon::create(2026, 8, 18, 20, 0, 0, 'UTC'));

        $europe       = GameServerRegion::where('key', GameServerRegion::EUROPE)->firstOrFail();
        $europeanUser = User::factory()->create(['game_server_region_id' => $europe->id]);
        $expansion    = GameVersion::getUserOrDefaultGameVersion($europeanUser)->expansion;

        $seasonService = app(SeasonServiceInterface::class);
        $europeSeason  = $seasonService->getCurrentSeason($europe, $expansion);
        $defaultSeason = $seasonService->getCurrentSeason(GameServerRegion::getDefaultRegion(), $expansion);
        $this->assertNotSame($defaultSeason?->id, $europeSeason?->id, 'The regions should be in different seasons at this time');

        try {
            // Act
            $response = $this->actingAs($europeanUser)->get(route('home'));

            // Assert
            $response->assertOk();
            $this->assertSame($europeSeason?->id, $response->viewData('currentSeason')?->id);
        } finally {
            $europeanUser->delete();
        }
    }

    /**
     * Midnight releases on the Americas' Tuesday reset and on Europe's Wednesday reset, so in between a European
     * visitor is still in The War Within.
     */
    #[Test]
    public function affixes_givenEuropeanUserBetweenTheAmericasAndEuropeExpansionReleases_showsEuropesCurrentExpansion(): void
    {
        // Arrange - Tuesday 2026-03-03 20:00 UTC
        $this->travelTo(Carbon::create(2026, 3, 3, 20, 0, 0, 'UTC'));

        $europeanUser = User::factory()->create(['game_server_region_id' => GameServerRegion::ALL[GameServerRegion::EUROPE]]);

        try {
            // Act
            $response = $this->actingAs($europeanUser)->get(route('misc.affixes'));

            // Assert
            $response->assertOk();
            $this->assertSame(Expansion::EXPANSION_TWW, $response->viewData('expansion')->key);
        } finally {
            $europeanUser->delete();
        }
    }

    #[Test]
    public function affixes_givenEuropeanUserBetweenTheAmericasAndEuropeResets_listsRoutesOfEuropesAffixGroups(): void
    {
        // Arrange - Tuesday 2026-09-15 20:00 UTC: the Americas have reset, Europe has not
        $this->travelTo(Carbon::create(2026, 9, 15, 20, 0, 0, 'UTC'));

        $europe       = GameServerRegion::where('key', GameServerRegion::EUROPE)->firstOrFail();
        $europeanUser = User::factory()->create(['game_server_region_id' => $europe->id]);

        $seasonAffixGroupService = app(SeasonAffixGroupServiceInterface::class);
        $midnightS2              = Season::findOrFail(Season::SEASON_MIDNIGHT_S2);
        $europeAffixGroupIds     = [
            $seasonAffixGroupService->getCurrentAffixGroup($midnightS2, $europe)?->id,
            $seasonAffixGroupService->getNextAffixGroup($midnightS2, $europe)?->id,
        ];
        $defaultAffixGroupIds = [
            $seasonAffixGroupService->getCurrentAffixGroup($midnightS2, GameServerRegion::getDefaultRegion())?->id,
            $seasonAffixGroupService->getNextAffixGroup($midnightS2, GameServerRegion::getDefaultRegion())?->id,
        ];
        $this->assertNotSame($defaultAffixGroupIds, $europeAffixGroupIds, 'The regions should be a week apart at this time');

        $listedAffixGroupIds = [];
        $this->mock(DiscoverServiceInterface::class, static function (MockInterface $mock) use (&$listedAffixGroupIds): void {
            $mock->shouldReceive('withLimit')->andReturnSelf();
            $mock->shouldReceive('popularByAffixGroup')->andReturnUsing(static function (AffixGroupBase $affixGroup) use (&$listedAffixGroupIds) {
                $listedAffixGroupIds[] = $affixGroup->id;

                return collect();
            });
        });

        try {
            // Act
            $response = $this->actingAs($europeanUser)->get(route('misc.affixes'));

            // Assert
            $response->assertOk();
            $this->assertSame($europeAffixGroupIds, $listedAffixGroupIds);
        } finally {
            $europeanUser->delete();
        }
    }
}
