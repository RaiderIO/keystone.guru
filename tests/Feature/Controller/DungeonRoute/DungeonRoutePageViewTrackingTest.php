<?php

namespace Tests\Feature\Controller\DungeonRoute;

use App\Jobs\ProcessRouteFloorThumbnail;
use App\Models\CombatLog\ChallengeModeRun;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\PageView;
use App\Models\PublishedState;
use ArrayObject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * When and how the pages of a route count their view.
 */
#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group('PageView')]
#[Group(Tier::FULL)]
final class DungeonRoutePageViewTrackingTest extends PublicTestCase
{
    private const string BROWSER_USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/139.0.0.0 Safari/537.36';

    private const string CRAWLER_USER_AGENT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

    private DungeonRoute $dungeonRoute;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->dungeonRoute = DungeonRoute::factory()->create([
            'expires_at'         => null,
            'views'              => 0,
            'views_embed'        => 0,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);
        // Only a route of a run can be presented; the route deletes it again
        ChallengeModeRun::factory()->create([
            'dungeon_id'       => $this->dungeonRoute->dungeon_id,
            'dungeon_route_id' => $this->dungeonRoute->id,
        ]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            if (isset($this->dungeonRoute)) {
                $this->pageViews()->delete();
                $this->dungeonRoute->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    #[DataProvider('page_givenAVisit_countsTheViewAfterTheResponse_dataProvider')]
    public function page_givenAVisit_countsTheViewAfterTheResponse(string $routeName, int $source): void
    {
        // Arrange
        $url                  = $this->url($routeName);
        $writesBeforeResponse = null;
        $writes               = $this->recordWrites();
        Event::listen(RequestHandled::class, static function () use (&$writesBeforeResponse, $writes): void {
            $writesBeforeResponse = $writes->getArrayCopy();
        });

        // Act
        $response = $this->get($url);

        // Assert
        $response->assertOk();
        $this->assertSame([], $writesBeforeResponse);
        $this->assertSame([$source], $this->pageViews()->pluck('source')->all());
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function page_givenAVisit_countsTheViewAfterTheResponse_dataProvider(): array
    {
        return [
            'view'    => ['dungeonroute.view', DungeonRoute::PAGE_VIEW_SOURCE_VIEW_ROUTE],
            'present' => ['dungeonroute.present', DungeonRoute::PAGE_VIEW_SOURCE_PRESENT_ROUTE],
            'embed'   => ['dungeonroute.embed', DungeonRoute::PAGE_VIEW_SOURCE_VIEW_EMBED],
        ];
    }

    #[Test]
    #[DataProvider('page_givenACrawler_countsNoViewWhereABrowserCountsOne_dataProvider')]
    public function page_givenACrawler_countsNoViewWhereABrowserCountsOne(string $routeName, int $source, int $views, int $viewsEmbed): void
    {
        // Arrange
        $url = $this->url($routeName);

        // Act
        $this->get($url, ['User-Agent' => self::CRAWLER_USER_AGENT])->assertOk();
        $sourcesAfterCrawler  = $this->pageViews()->pluck('source')->all();
        $countersAfterCrawler = $this->dungeonRoute->refresh()->only(['views', 'views_embed']);

        $this->get($url, ['User-Agent' => self::BROWSER_USER_AGENT])->assertOk();
        $sourcesAfterBrowser  = $this->pageViews()->pluck('source')->all();
        $countersAfterBrowser = $this->dungeonRoute->refresh()->only(['views', 'views_embed']);

        // Assert
        $this->assertSame([], $sourcesAfterCrawler);
        $this->assertSame(['views' => 0, 'views_embed' => 0], $countersAfterCrawler);
        $this->assertSame([$source], $sourcesAfterBrowser);
        $this->assertSame(['views' => $views, 'views_embed' => $viewsEmbed], $countersAfterBrowser);
    }

    /**
     * @return array<string, array{string, int, int, int}>
     */
    public static function page_givenACrawler_countsNoViewWhereABrowserCountsOne_dataProvider(): array
    {
        return [
            'view' => ['dungeonroute.view', DungeonRoute::PAGE_VIEW_SOURCE_VIEW_ROUTE, 1, 0],
            // A presentation has no counter of its own
            'present' => ['dungeonroute.present', DungeonRoute::PAGE_VIEW_SOURCE_PRESENT_ROUTE, 0, 0],
            'embed'   => ['dungeonroute.embed', DungeonRoute::PAGE_VIEW_SOURCE_VIEW_EMBED, 0, 1],
        ];
    }

    #[Test]
    #[DataProvider('page_givenAFloorThatDoesNotExist_countsOnlyThePageItRedirectsTo_dataProvider')]
    public function page_givenAFloorThatDoesNotExist_countsOnlyThePageItRedirectsTo(string $routeName, int $source): void
    {
        // Arrange
        $url = route($routeName, [
            'dungeon'      => $this->dungeonRoute->dungeon,
            'dungeonroute' => $this->dungeonRoute,
            'title'        => $this->dungeonRoute->getTitleSlug(),
            'floorIndex'   => 99,
        ]);

        // Act
        $target               = (string)$this->get($url)->assertRedirect()->headers->get('Location');
        $sourcesAfterRedirect = $this->pageViews()->pluck('source')->all();
        $this->get($target)->assertOk();
        $sourcesAfterTarget = $this->pageViews()->pluck('source')->all();

        // Assert
        $this->assertSame([], $sourcesAfterRedirect);
        $this->assertSame([$source], $sourcesAfterTarget);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function page_givenAFloorThatDoesNotExist_countsOnlyThePageItRedirectsTo_dataProvider(): array
    {
        return [
            'view'    => ['dungeonroute.view.floor', DungeonRoute::PAGE_VIEW_SOURCE_VIEW_ROUTE],
            'present' => ['dungeonroute.present.floor', DungeonRoute::PAGE_VIEW_SOURCE_PRESENT_ROUTE],
        ];
    }

    #[Test]
    public function viewFloor_givenACrawler_stampsTheRouteAndQueuesItsMissingThumbnail(): void
    {
        // Arrange
        $url = $this->url('dungeonroute.view');
        DungeonRoute::query()->whereKey($this->dungeonRoute->id)->toBase()->update([
            'last_accessed_at' => now()->subDay()->toDateTimeString(),
            'updated_at'       => now()->subDay()->toDateTimeString(),
        ]);

        // Act
        $response = $this->get($url, ['User-Agent' => self::CRAWLER_USER_AGENT]);

        // Assert
        $response->assertOk();
        $this->assertTrue($this->dungeonRoute->refresh()->isAccessedToday());
        Queue::assertPushed(ProcessRouteFloorThumbnail::class);
    }

    #[Test]
    public function viewFloor_givenAVisit_stampsTheRouteAsAccessedToday(): void
    {
        // Arrange
        $url = $this->url('dungeonroute.view');

        // Act
        $response = $this->get($url);

        // Assert
        $response->assertOk();
        $this->dungeonRoute->refresh();
        $this->assertSame(1, $this->dungeonRoute->views);
        $this->assertTrue($this->dungeonRoute->isAccessedToday());
    }

    #[Test]
    public function viewFloor_givenASessionCookie_countsAReloadOnce(): void
    {
        // Arrange
        $url = $this->url('dungeonroute.view');
        $this->withCookie(config('session.cookie'), Str::random(40));

        // Act
        $this->get($url)->assertOk();
        $this->get($url)->assertOk();

        // Assert
        $this->assertSame(1, $this->pageViews()->count());
        $this->assertSame(1, $this->dungeonRoute->refresh()->views);
    }

    #[Test]
    public function viewFloor_givenNoSessionCookie_countsWithoutLookingForAnEarlierView(): void
    {
        // Arrange
        $url     = $this->url('dungeonroute.view');
        $lookups = 0;
        DB::listen(static function ($query) use (&$lookups): void {
            $lookups += (int)str_starts_with($query->sql, 'select * from `page_views`');
        });

        // Act
        $this->get($url)->assertOk();
        $lookupsWithoutCookie = $lookups;
        $this->withCookie(config('session.cookie'), Str::random(40))->get($url)->assertOk();

        // Assert
        $this->assertSame(0, $lookupsWithoutCookie);
        $this->assertSame(1, $lookups);
        $this->assertSame(2, $this->pageViews()->count());
    }

    /**
     * @return ArrayObject<int, string> The writes to the tables of the view bookkeeping, filled as they run
     */
    private function recordWrites(): ArrayObject
    {
        $writes = new ArrayObject();
        DB::listen(static function ($query) use ($writes): void {
            if (preg_match('/^(insert into|update) `(page_views|dungeon_routes)`/', $query->sql) === 1) {
                $writes->append($query->sql);
            }
        });

        return $writes;
    }

    /**
     * @return Builder<PageView>
     */
    private function pageViews(): Builder
    {
        return PageView::query()->where('model_class', DungeonRoute::class)->where('model_id', $this->dungeonRoute->id);
    }

    /**
     * The view and present pages redirect to the floor they open on, without counting a view.
     */
    private function url(string $routeName): string
    {
        $url = route($routeName, [
            'dungeon'      => $this->dungeonRoute->dungeon,
            'dungeonroute' => $this->dungeonRoute,
            'title'        => $this->dungeonRoute->getTitleSlug(),
        ]);

        return $routeName === 'dungeonroute.embed' ? $url : (string)$this->get($url)->assertRedirect()->headers->get('Location');
    }
}
