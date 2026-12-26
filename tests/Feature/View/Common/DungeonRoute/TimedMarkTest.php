<?php

namespace Tests\Feature\View\Common\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\User;
use App\Models\UserCharacter;
use App\Repositories\Interfaces\UserCharacterBestRunRepositoryInterface;
use App\Service\BattleNet\BattleNetAccountLinkServiceInterface;
use App\Service\Cache\CacheService;
use App\Service\Cache\CacheServiceInterface;
use App\Service\DungeonRoute\DungeonRouteAuthorCharacterPageResolver;
use App\Service\Season\SeasonServiceInterface;
use App\Service\UserCharacter\UserCharacterScoreServiceInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesTimedRoutes;
use Tests\TestCases\PublicTestCase;

/**
 * The badge on a route's card with the highest key its author timed of the dungeon.
 */
#[Group('View')]
#[Group('TimedMark')]
final class TimedMarkTest extends PublicTestCase
{
    use CreatesTimedRoutes;

    /**
     * The cards are cached per route, so this renders the same card with the cache on every time.
     *
     * @param view-string $view
     */
    #[Test]
    #[DataProvider('card_DataProvider')]
    public function render_givenACachedCard_followsTheRunsAndTheFeatureAtOnce(string $view): void
    {
        // Arrange
        $author    = $this->createAuthor();
        $character = $this->createCharacter($author, isPublic: true);
        $route     = $this->createRouteBy($author);
        // Outside production the bound service caches nothing
        app()->instance(CacheServiceInterface::class, app(CacheService::class));

        try {
            // Act
            $withoutRun = $this->renderCard($view, $route);
            $this->createTimedRun($character, 10);
            $withRun = $this->renderCard($view, $route);
            $character->bestRuns()->update(['key_level' => 11]);
            $withHigherRun = $this->renderCard($view, $route);
            $withoutFlag   = $this->renderCard($view, $route, isActive: false);
            $withRunHit    = $this->renderCard($view, $route);
            $author->characters()->get()->each(static fn(UserCharacter $userCharacter) => $userCharacter->delete());
            $unlinked = $this->renderCard($view, $route);

            // Assert
            $this->assertStringNotContainsString('timed_mark', $withoutRun);
            $this->assertStringContainsString(e(__('view_common.dungeonroute.timedmark.tooltip', ['level' => 10])), $withRun);
            $this->assertStringContainsString(e(__('view_common.dungeonroute.timedmark.tooltip', ['level' => 11])), $withHigherRun);
            $this->assertStringNotContainsString('timed_mark', $withoutFlag);
            $this->assertStringContainsString('timed_mark', $withRunHit);
            $this->assertStringNotContainsString('timed_mark', $unlinked);
        } finally {
            DungeonRoute::dropCaches($route->id);
            $this->deleteRoutesAndUsers([$route], [$author]);
        }
    }

    /** @param view-string $view */
    #[Test]
    #[DataProvider('card_DataProvider')]
    public function render_givenACachedCard_followsTheShownCharacterAtOnce(string $view): void
    {
        // Arrange
        $author       = $this->createAuthor();
        $timedIt      = $this->createCharacter($author, isPublic: true);
        $timedNothing = $this->createCharacter($author);
        $this->createTimedRun($timedIt, 20);
        $route = $this->createRouteBy($author);
        // Outside production the bound service caches nothing
        app()->instance(CacheServiceInterface::class, app(CacheService::class));

        try {
            $marked = ['shown at first' => str_contains($this->renderCard($view, $route), 'timed_mark')];

            // Act
            foreach (['switched' => $timedNothing, 'switched back' => $timedIt, 'hidden' => null] as $step => $userCharacter) {
                app(BattleNetAccountLinkServiceInterface::class)->setPublicCharacter($author, $userCharacter);
                $marked[$step] = str_contains($this->renderCard($view, $route), 'timed_mark');
            }

            // Assert
            $this->assertSame(['shown at first' => true, 'switched' => false, 'switched back' => true, 'hidden' => false], $marked);
        } finally {
            DungeonRoute::dropCaches($route->id);
            $this->deleteRoutesAndUsers([$route], [$author]);
        }
    }

    /** @param view-string $view */
    #[Test]
    #[DataProvider('card_DataProvider')]
    public function render_givenATimedRoute_showsTheTimedLevelAndLinksToTheCharacter(string $view): void
    {
        // Arrange
        $author = $this->createAuthor();
        $this->createTimedRun($this->createCharacter($author, isPublic: true), 27);
        $route = $this->createRouteBy($author, ['level_min' => 12, 'level_max' => 28]);

        try {
            // Act
            $html = $this->renderCard($view, $route);

            // Assert
            $this->assertStringContainsString(e(__('view_common.dungeonroute.timedmark.tooltip', ['level' => 27])), $html);
            $this->assertStringContainsString(sprintf('aria-label="%s"', __('view_common.dungeonroute.timedmark.accessible_name', ['level' => 27])), $html);
            $this->assertStringContainsString(sprintf('href="https://raiderio.com/characters/eu/tarren-mill/%s"', self::CHARACTER_NAME), $html);
            $this->assertMatchesRegularExpression('/<a class="timed_mark [^>]*>\s*<i [^>]*><\/i>\s*\+27\s*<\/a>/', $html);
        } finally {
            DungeonRoute::dropCaches($route->id);
            $this->deleteRoutesAndUsers([$route], [$author]);
        }
    }

    /**
     * Both characters qualify the route, so only the link tells the two cached cards apart.
     *
     * @param view-string $view
     */
    #[Test]
    #[DataProvider('card_DataProvider')]
    public function render_givenACachedCardAndAnotherCharacterThatTimedIt_linksToTheShownOne(string $view): void
    {
        // Arrange
        $author = $this->createAuthor();
        $first  = $this->createCharacter($author, isPublic: true);
        $second = $this->createCharacter($author);
        UserCharacter::query()->whereKey($second->id)->update(['name' => 'Zzqsecond']);
        $this->createTimedRun($first, 20);
        $this->createTimedRun($second, 20);
        $route = $this->createRouteBy($author);
        // Outside production the bound service caches nothing
        app()->instance(CacheServiceInterface::class, app(CacheService::class));

        try {
            $firstShown = $this->renderCard($view, $route);

            // Act
            app(BattleNetAccountLinkServiceInterface::class)->setPublicCharacter($author, $second);
            $secondShown = $this->renderCard($view, $route);

            // Assert
            $this->assertStringContainsString(sprintf('/%s"', self::CHARACTER_NAME), $firstShown);
            $this->assertStringNotContainsString('Zzqsecond', $firstShown);
            $this->assertStringContainsString('/Zzqsecond"', $secondShown);
            $this->assertStringNotContainsString(self::CHARACTER_NAME, $secondShown);
        } finally {
            DungeonRoute::dropCaches($route->id);
            $this->deleteRoutesAndUsers([$route], [$author]);
        }
    }

    /** @param view-string $view */
    #[Test]
    #[DataProvider('card_DataProvider')]
    public function render_givenACachedCardInANewSeason_showsLastSeasonsScoreUntilTheNewOneReplacesIt(string $view): void
    {
        // Arrange
        $author         = $this->createAuthor();
        $character      = $this->createCharacter($author, isPublic: true);
        $route          = $this->createRouteBy($author);
        $region         = $character->gameServerRegion;
        $startedSeasons = app(SeasonServiceInterface::class)->getStartedSeasons($region);
        $this->setScore($character, 3000, seasonId: $startedSeasons->get(1)?->id);
        $this->travelTo($startedSeasons->firstOrFail()->start($region)->addDays(3));
        app()->instance(CacheServiceInterface::class, app(CacheService::class));

        try {
            // Act
            $withLastSeasons = $this->renderCard($view, $route, true);
            $this->setScore($character, 3000);
            $withThisSeasons = $this->renderCard($view, $route, true);

            // Assert
            $this->assertStringContainsString('>3000</a>', $withLastSeasons);
            $this->assertStringContainsString(__('view_common.user.raiderioscore.tooltip_previous_season'), $withLastSeasons);
            $this->assertStringContainsString('>3000</a>', $withThisSeasons);
            $this->assertStringContainsString(__('view_common.user.raiderioscore.tooltip'), $withThisSeasons);
        } finally {
            DungeonRoute::dropCaches($route->id);
            $this->deleteRoutesAndUsers([$route], [$author]);
        }
    }

    /** @param view-string $view */
    #[Test]
    #[DataProvider('card_DataProvider')]
    public function render_givenACachedCard_followsTheScoreAtOnce(string $view): void
    {
        // Arrange
        $author    = $this->createAuthor();
        $character = $this->createCharacter($author, isPublic: true);
        $hidden    = $this->createCharacter($author);
        $this->setScore($hidden, 3999);
        $route = $this->createRouteBy($author);
        // Outside production the bound service caches nothing
        app()->instance(CacheServiceInterface::class, app(CacheService::class));
        $findScore = function (bool $isActive = true) use ($view, $route): ?string {
            preg_match('/<a class="raiderio_score .*?<\/a>/s', $this->renderCard($view, $route, $isActive), $matches);

            return $matches[0] ?? null;
        };

        try {
            // Act
            $withoutScore = $findScore();
            $this->setScore($character, 2500.5, '#a335ee');
            $withScore = $findScore();
            $this->setScore($character, 3012.4, '#a335ee');
            $withHigherScore = $findScore();
            $this->setScore($character, 3012.4, '#ff8000');
            $withOtherColor = $findScore();
            $withoutFlag    = $findScore(isActive: false);
            app(BattleNetAccountLinkServiceInterface::class)->setPublicCharacter($author, null);
            $withoutShownCharacter = $findScore();

            // Assert
            $this->assertNull($withoutScore);
            $this->assertStringContainsString('>2501</a>', (string)$withScore);
            $this->assertStringContainsString('style="color: #a335ee"', (string)$withScore);
            $this->assertStringContainsString(sprintf('href="https://raiderio.com/characters/eu/tarren-mill/%s"', self::CHARACTER_NAME), (string)$withScore);
            $this->assertStringContainsString('>3012</a>', (string)$withHigherScore);
            $this->assertStringContainsString('style="color: #ff8000"', (string)$withOtherColor);
            $this->assertNull($withoutFlag);
            $this->assertNull($withoutShownCharacter);
        } finally {
            DungeonRoute::dropCaches($route->id);
            $this->deleteRoutesAndUsers([$route], [$author]);
        }
    }

    /** @return array<string, array{string}> */
    public static function card_DataProvider(): array
    {
        return [
            'row'    => ['common.dungeonroute.cardrow'],
            'hero'   => ['common.dungeonroute.cardhero'],
            'poster' => ['common.dungeonroute.cardposter'],
        ];
    }

    /** @param view-string $view */
    #[Test]
    #[DataProvider('list_DataProvider')]
    public function render_givenAListWithoutAResolver_showsTheCharactersWithTwoQueries(string $view, bool $isGrouped): void
    {
        // Arrange
        $viewer      = $this->createViewer();
        $authors     = [$this->createAuthor(), $this->createAuthor()];
        $timedRoutes = [];
        $otherRoutes = [];
        foreach ($authors as $author) {
            $this->createTimedRun($character = $this->createCharacter($author, isPublic: true), 12);
            $this->setScore($character, 2500.5);
            $timedRoutes[] = $this->createRouteBy($author, ['level_min' => 12]);
            $otherRoutes[] = $this->createRouteBy($author, ['level_min' => 13]);
        }
        $routes = DungeonRoute::query()->withCardRelations()->whereKey(collect([...$timedRoutes, ...$otherRoutes])->pluck('id'))->get();
        $this->actingAs($viewer);

        try {
            // Act
            [$html, $queries] = $this->countCharacterQueries(static fn(): string => view($view, ['dungeonroutes' => $isGrouped ? collect(['a' => $routes->take(2), 'b' => $routes->skip(2)->values()]) : $routes, 'cache' => false])->render());

            // Assert
            $this->assertSame(4, substr_count($html, 'class="card_dungeonroute '));
            $this->assertSame(2, substr_count($html, 'class="timed_mark '));
            $this->assertSame(4, substr_count($html, 'class="raiderio_score '));
            // The timed keys, the shown characters and their scores
            $this->assertSame(3, $queries);
        } finally {
            Auth::logout();
            $this->deleteRoutesAndUsers([...$timedRoutes, ...$otherRoutes], [...$authors, $viewer]);
        }
    }

    /** @return array<string, array{string, bool}> */
    public static function list_DataProvider(): array
    {
        return [
            'rows'            => ['common.dungeonroute.leaderboard', false],
            'posters'         => ['common.dungeonroute.cardlist', false],
            'grouped posters' => ['common.dungeonroute.cardlist', true],
        ];
    }

    /**
     * Pages with several lists of cards, each of which has to share the page's one lookup.
     */
    #[Test]
    #[DataProvider('page_DataProvider')]
    public function page_givenTheFeatureIsOn_showsTheCharactersWithTwoQueries(string $page): void
    {
        // Arrange
        $viewer = $this->createViewer();
        $author = $this->createAuthor();
        $this->createTimedRun($character = $this->createCharacter($author, isPublic: true), 12);
        $this->setScore($character, 2500.5);
        $routes = $this->createTopRoutes($author);

        try {
            // Act
            [$response, $queries] = $this->countCharacterQueries(fn(): TestResponse => $this->actingAs($viewer)->get($this->pageUrl($page)));

            // Assert
            $response->assertOk();
            $response->assertSee($routes[0]->title);
            $response->assertSee('class="timed_mark ', false);
            $response->assertSee('class="raiderio_score ', false);
            // The timed keys, the shown characters and their scores
            $this->assertSame(3, $queries);
        } finally {
            $this->deleteRoutesAndUsers($routes, [$author, $viewer]);
            Cache::store('tmp_file')->flush();
        }
    }

    #[Test]
    #[DataProvider('page_DataProvider')]
    public function page_givenTheFeatureIsOffForTheViewer_marksNothingWithoutAQuery(string $page): void
    {
        // Arrange
        $viewer = $this->createViewer(battleNetCharacters: false);
        $author = $this->createAuthor();
        $this->createTimedRun($character = $this->createCharacter($author, isPublic: true), 12);
        $this->setScore($character, 2500.5);
        $routes = $this->createTopRoutes($author);

        try {
            // Act
            [$response, $queries] = $this->countCharacterQueries(fn(): TestResponse => $this->actingAs($viewer)->get($this->pageUrl($page)));

            // Assert
            $response->assertOk();
            $response->assertSee($routes[0]->title);
            $response->assertDontSee('timed_mark');
            $response->assertDontSee('raiderio_score');
            $this->assertSame(0, $queries);
        } finally {
            $this->deleteRoutesAndUsers($routes, [$author, $viewer]);
            Cache::store('tmp_file')->flush();
        }
    }

    /** @return array<string, array{string}> */
    public static function page_DataProvider(): array
    {
        return [
            'heroes and rows of a dungeon' => ['dungeon'],
            'popular and new of a season'  => ['season'],
        ];
    }

    /**
     * Enough routes for the dungeon page to have rows below its three heroes, on pages that do not have them cached yet.
     *
     * @return array<int, DungeonRoute>
     */
    private function createTopRoutes(User $author): array
    {
        Cache::store('tmp_file')->flush();

        return array_map(fn(int $index): DungeonRoute => $this->createRouteBy($author, [
            'title'        => sprintf('ZzTimedRoute%d', $index),
            'popularity'   => 1000000 - $index,
            'published_at' => now(),
        ]), range(1, 5));
    }

    private function pageUrl(string $page): string
    {
        $gameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();

        return $page === 'dungeon'
            ? route('dungeonroutes.discoverdungeon', ['gameVersion' => $gameVersion, 'dungeon' => $this->seasonDungeon()])
            : route('dungeonroutes.season', ['gameVersion' => $gameVersion, 'season' => $this->currentSeason()->index]);
    }

    /** @param view-string $view */
    private function renderCard(string $view, DungeonRoute $dungeonRoute, bool $isActive = true): string
    {
        return view($view, [
            'dungeonroute'            => $dungeonRoute,
            'cache'                   => true,
            'authorCharacterResolver' => new DungeonRouteAuthorCharacterPageResolver(
                app(UserCharacterBestRunRepositoryInterface::class),
                app(UserCharacterScoreServiceInterface::class),
                collect([$dungeonRoute]),
                $isActive,
            ),
        ])->render();
    }
}
