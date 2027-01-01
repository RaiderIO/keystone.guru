<?php

namespace Tests\Feature\Controller\DungeonRoute;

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
