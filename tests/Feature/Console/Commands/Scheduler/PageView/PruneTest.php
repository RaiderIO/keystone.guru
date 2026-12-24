<?php

namespace Tests\Feature\Console\Commands\Scheduler\PageView;

use App\Console\Commands\Scheduler\PageView\Prune;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\PageView;
use App\Models\PageViewCount;
use App\Models\User;
use App\Models\UserDungeonViewWeek;
use App\Repositories\Interfaces\PageViewCountRepositoryInterface;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('PageView')]
#[Group(Tier::FULL)]
final class PruneTest extends PublicTestCase
{
    private const int UNKNOWN_ID = 999999999;

    private const int DUNGEON_ID = 1;

    /** @var array<int> */
    private array $createdIds = [];

    /** @var array<int, User> */
    private array $createdUsers = [];

    /** @var array<int, DungeonRoute> */
    private array $createdDungeonRoutes = [];

    private int $maxPageViewCountIdBefore = 0;

    private int $maxUserDungeonViewWeekIdBefore = 0;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->maxPageViewCountIdBefore       = (int)PageViewCount::query()->max('id');
        $this->maxUserDungeonViewWeekIdBefore = (int)UserDungeonViewWeek::query()->max('id');
        config(['keystoneguru.page_views.dungeon_view_weeks.first_week_start' => '2020-01-06']);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            PageView::query()->whereIn('id', $this->createdIds)->delete();
            PageViewCount::query()->where('id', '>', $this->maxPageViewCountIdBefore)->delete();
            UserDungeonViewWeek::query()->where('id', '>', $this->maxUserDungeonViewWeekIdBefore)->delete();
            foreach ($this->createdDungeonRoutes as $dungeonRoute) {
                $dungeonRoute->delete();
            }
            foreach ($this->createdUsers as $user) {
                $user->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function handle_givenOldPageViews_deletesThemAndKeepsRecent(): void
    {
        // Arrange
        $retentionDays = config('keystoneguru.page_views.retention_days');

        $old = PageView::forceCreate([
            'user_id'     => -1,
            'model_id'    => 999999,
            'model_class' => 'TestModel',
            'session_id'  => 'test-session-old',
            'source'      => null,
            'created_at'  => Carbon::now()->subDays($retentionDays + 1),
            'updated_at'  => Carbon::now()->subDays($retentionDays + 1),
        ]);
        $this->createdIds[] = $old->id;

        $recent = PageView::forceCreate([
            'user_id'     => -1,
            'model_id'    => 999999,
            'model_class' => 'TestModel',
            'session_id'  => 'test-session-recent',
            'source'      => null,
            'created_at'  => Carbon::now()->subDays($retentionDays - 1),
            'updated_at'  => Carbon::now()->subDays($retentionDays - 1),
        ]);
        $this->createdIds[] = $recent->id;

        // Act
        $this->artisan(Prune::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseMissing('page_views', ['id' => $old->id]);
        $this->assertDatabaseHas('page_views', ['id' => $recent->id]);

        // Remove recent from cleanup since the command already removed old
        $this->createdIds = array_filter($this->createdIds, static fn(int $id) => $id === $recent->id);
    }

    #[Test]
    public function handle_givenPageViewsOfYesterday_aggregatesThemPerModelAndSourceBeforePruning(): void
    {
        // Arrange
        $retentionDays = config('keystoneguru.page_views.retention_days');
        $yesterday     = Carbon::yesterday()->setTime(12, 0);
        $oldDay        = Carbon::today()->subDays($retentionDays + 1)->setTime(12, 0);

        $this->createPageView(999999, 1, $yesterday);
        $this->createPageView(999999, 1, $yesterday);
        $this->createPageView(999999, 1, $yesterday);
        $this->createPageView(999999, null, $yesterday);
        $this->createPageView(999998, 1, $yesterday);
        $this->createPageView(999999, 1, Carbon::now());
        $old = $this->createPageView(999999, 1, $oldDay);

        // Act
        $this->artisan(Prune::class)->assertSuccessful();

        // Assert
        $this->assertSame(3, $this->getViews(999999, 1, $yesterday));
        $this->assertSame(1, $this->getViews(999999, 0, $yesterday));
        $this->assertSame(1, $this->getViews(999998, 1, $yesterday));
        $this->assertNull($this->getViews(999999, 1, Carbon::today()), 'Today is still collecting page views');
        $this->assertNull($this->getViews(999999, 1, $oldDay), 'Days outside the retention window are not aggregated');
        $this->assertDatabaseMissing('page_views', ['id' => $old->id]);
    }

    #[Test]
    public function handle_givenAnAggregatedDay_onlyAggregatesTheDaysAfterIt(): void
    {
        // Arrange
        $latestAggregatedDay = Carbon::today()->subDays(3);
        PageViewCount::factory()->create([
            'model_class' => 'TestModel',
            'model_id'    => 999999,
            'source'      => 1,
            'viewed_on'   => $latestAggregatedDay->toDateString(),
            'views'       => 1,
        ]);

        $before = $this->createPageView(999999, 1, Carbon::today()->subDays(4)->setTime(12, 0));
        $after  = $this->createPageView(999999, 1, Carbon::today()->subDays(2)->setTime(12, 0));

        // Act
        $this->artisan(Prune::class)->assertSuccessful();

        // Assert
        $this->assertNull($this->getViews(999999, 1, Carbon::parse($before->created_at)));
        $this->assertSame(1, $this->getViews(999999, 1, Carbon::parse($after->created_at)));
    }

    #[Test]
    public function handle_givenAnAggregatedDayOutsideTheRetentionWindow_aggregatesOnlyTheDaysInsideIt(): void
    {
        // Arrange
        $retentionDays = config('keystoneguru.page_views.retention_days');
        PageViewCount::factory()->create([
            'model_class' => 'TestModel',
            'model_id'    => 999999,
            'source'      => 1,
            'viewed_on'   => Carbon::today()->subDays($retentionDays + 5)->toDateString(),
            'views'       => 1,
        ]);

        $outsideWindow = $this->createPageView(999999, 1, Carbon::today()->subDays($retentionDays + 2)->setTime(12, 0));
        $yesterday     = $this->createPageView(999999, 1, Carbon::yesterday()->setTime(12, 0));

        // Act
        $this->artisan(Prune::class)->assertSuccessful();

        // Assert
        $this->assertNull($this->getViews(999999, 1, Carbon::parse($outsideWindow->created_at)), 'A day the prune may already have cut into is never aggregated');
        $this->assertSame(1, $this->getViews(999999, 1, Carbon::parse($yesterday->created_at)));
    }

    #[Test]
    public function handle_givenAggregationFails_doesNotPrune(): void
    {
        // Arrange
        $retentionDays = config('keystoneguru.page_views.retention_days');
        $old           = $this->createPageView(999999, 1, Carbon::now()->subDays($retentionDays + 1));

        $pageViewCountRepository = $this->createStubPublic(PageViewCountRepositoryInterface::class);
        $pageViewCountRepository->method('getLatestViewedOn')->willReturn(null);
        $pageViewCountRepository->method('aggregateDay')->willThrowException(new RuntimeException('Aggregation failed'));
        app()->instance(PageViewCountRepositoryInterface::class, $pageViewCountRepository);

        // Act
        $this->artisan(Prune::class)->assertFailed();

        // Assert
        $this->assertDatabaseHas('page_views', ['id' => $old->id]);
    }

    #[Test]
    public function handle_givenViewsOfACompletedWeek_storesThemPerUserAndDungeon(): void
    {
        // Arrange
        $monday  = $this->travelToWednesday()->subWeek();
        $user    = $this->createUser();
        $route   = $this->createDungeonRoute();
        $route2  = $this->createDungeonRoute($route->dungeon_id);
        $dungeon = Dungeon::query()->whereKeyNot($route->dungeon_id)->firstOrFail();

        $this->createUserPageView($user->id, DungeonRoute::class, $route->id, DungeonRoute::PAGE_VIEW_SOURCE_VIEW_ROUTE, $monday);
        $this->createUserPageView($user->id, DungeonRoute::class, $route->id, DungeonRoute::PAGE_VIEW_SOURCE_PRESENT_ROUTE, $monday->copy()->addDays(3));
        $this->createUserPageView($user->id, DungeonRoute::class, $route2->id, DungeonRoute::PAGE_VIEW_SOURCE_VIEW_ROUTE, $monday->copy()->addDays(3));
        $this->createUserPageView($user->id, Dungeon::class, $route->dungeon_id, Dungeon::PAGE_VIEW_SOURCE_VIEW_DUNGEON, $monday->copy()->addWeek()->subSecond());
        $this->createUserPageView($user->id, Dungeon::class, $dungeon->id, Dungeon::PAGE_VIEW_SOURCE_VIEW_DUNGEON, $monday);

        // Act
        $this->artisan(Prune::class)->assertSuccessful();

        // Assert
        $this->assertSame([
            [$monday->toDateString(), $route->dungeon_id, 4, 2],
            [$monday->toDateString(), $dungeon->id, 1, 0],
        ], $this->getWeeks($user->id));
    }

    #[Test]
    public function handle_givenViewsOfTheCurrentWeek_doesNotStoreThemYet(): void
    {
        // Arrange - the view of last Sunday is the positive control
        $monday = $this->travelToWednesday();
        $user   = $this->createUser();
        $this->createUserDungeonView($user->id, $monday->copy()->subSecond());
        $this->createUserDungeonView($user->id, $monday);

        // Act
        $this->artisan(Prune::class)->assertSuccessful();

        // Assert
        $this->assertSame([[$monday->copy()->subWeek()->toDateString(), 1]], $this->getWeekViews($user->id));
    }

    #[Test]
    public function handle_givenAStoredWeek_leavesItAndCatchesUpOnTheWeeksAfterIt(): void
    {
        // Arrange - the stored count differs from the page views, so storing that week again would show
        $monday = $this->travelToWednesday();
        $user   = $this->createUser();
        UserDungeonViewWeek::factory()->create(['user_id' => $user->id, 'week_start' => $monday->copy()->subWeeks(3), 'dungeon_id' => self::DUNGEON_ID, 'views' => 7]);
        $this->createUserDungeonView($user->id, $monday->copy()->subWeeks(3));
        $this->createUserDungeonView($user->id, $monday->copy()->subWeeks(2));
        $this->createUserDungeonView($user->id, $monday->copy()->subWeek());

        // Act
        $this->artisan(Prune::class)->assertSuccessful();
        $weeksAfterFirstRun = $this->getWeekViews($user->id);
        $this->artisan(Prune::class)->assertSuccessful();

        // Assert
        $this->assertSame([
            [$monday->copy()->subWeeks(3)->toDateString(), 7],
            [$monday->copy()->subWeeks(2)->toDateString(), 1],
            [$monday->copy()->subWeek()->toDateString(), 1],
        ], $weeksAfterFirstRun);
        $this->assertSame($weeksAfterFirstRun, $this->getWeekViews($user->id));
    }

    #[Test]
    public function handle_givenAWeekThePruneMayHaveCutInto_skipsIt(): void
    {
        // Arrange - with 16 days kept, the week of two weeks ago starts on the 17th day back, a Wednesday run being
        // two days into its own week
        $monday = $this->travelToWednesday();
        config(['keystoneguru.page_views.retention_days' => 16]);
        $user = $this->createUser();
        $this->createUserDungeonView($user->id, $monday->copy()->subWeeks(2)->addDays(5));
        $this->createUserDungeonView($user->id, $monday->copy()->subWeek());

        // Act
        $this->artisan(Prune::class)->assertSuccessful();

        // Assert
        $this->assertSame([[$monday->copy()->subWeek()->toDateString(), 1]], $this->getWeekViews($user->id));
    }

    #[Test]
    public function handle_givenAWeekBeforeTheFirstWeek_skipsIt(): void
    {
        // Arrange
        $monday = $this->travelToWednesday();
        config(['keystoneguru.page_views.dungeon_view_weeks.first_week_start' => $monday->copy()->subWeek()->toDateString()]);
        $user = $this->createUser();
        $this->createUserDungeonView($user->id, $monday->copy()->subWeeks(2));
        $this->createUserDungeonView($user->id, $monday->copy()->subWeek());

        // Act
        $this->artisan(Prune::class)->assertSuccessful();

        // Assert
        $this->assertSame([[$monday->copy()->subWeek()->toDateString(), 1]], $this->getWeekViews($user->id));
    }

    #[Test]
    public function handle_givenViewsThatAreNotCounted_storesNoWeekForThem(): void
    {
        // Arrange - the one regular view is the positive control
        $lastWeek     = $this->travelToWednesday()->subWeek();
        $user         = $this->createUser();
        $optedOutUser = $this->createUser(['dungeon_view_weeks_opt_out' => true]);
        $route        = $this->createDungeonRoute();

        $this->createUserDungeonView($user->id, $lastWeek);
        $this->createUserDungeonView(-1, $lastWeek);
        $this->createUserDungeonView(self::UNKNOWN_ID, $lastWeek);
        $this->createUserDungeonView($optedOutUser->id, $lastWeek);
        $this->createUserPageView($user->id, Dungeon::class, self::DUNGEON_ID, Dungeon::PAGE_VIEW_SOURCE_VIEW_DUNGEON_EMBED, $lastWeek);
        $this->createUserPageView($user->id, Dungeon::class, self::DUNGEON_ID, Dungeon::PAGE_VIEW_SOURCE_VIEW_DUNGEON_HEATMAP_EMBED, $lastWeek);
        $this->createUserPageView($user->id, DungeonRoute::class, $route->id, DungeonRoute::PAGE_VIEW_SOURCE_VIEW_EMBED, $lastWeek);
        $this->createUserPageView($user->id, DungeonRoute::class, self::UNKNOWN_ID, DungeonRoute::PAGE_VIEW_SOURCE_VIEW_ROUTE, $lastWeek);

        // Act
        $this->artisan(Prune::class)->assertSuccessful();

        // Assert
        $this->assertSame(
            [['user_id' => $user->id, 'dungeon_id' => self::DUNGEON_ID, 'views' => 1]],
            UserDungeonViewWeek::query()
                ->where('id', '>', $this->maxUserDungeonViewWeekIdBefore)
                ->get(['user_id', 'dungeon_id', 'views'])
                ->toArray(),
        );
    }

    #[Test]
    public function handle_givenStoredWeeksPastTheirRetentionOrWithoutAUser_deletesOnlyThose(): void
    {
        // Arrange
        $monday       = $this->travelToWednesday();
        $cutoff       = Carbon::today()->subMonths(config('keystoneguru.page_views.dungeon_view_weeks.retention_months'));
        $user         = $this->createUser();
        $optedOutUser = $this->createUser(['dungeon_view_weeks_opt_out' => true]);
        $kept         = UserDungeonViewWeek::factory()->create(['user_id' => $user->id, 'week_start' => $cutoff]);
        UserDungeonViewWeek::factory()->create(['user_id' => $user->id, 'week_start' => $cutoff->copy()->subDay()]);
        UserDungeonViewWeek::factory()->create(['user_id' => $optedOutUser->id, 'week_start' => $monday->copy()->subWeek()]);
        UserDungeonViewWeek::factory()->create(['user_id' => self::UNKNOWN_ID, 'week_start' => $monday->copy()->subWeek()]);

        // Act
        $this->artisan(Prune::class)->assertSuccessful();

        // Assert
        $this->assertSame([$kept->id], UserDungeonViewWeek::query()->where('id', '>', $this->maxUserDungeonViewWeekIdBefore)->pluck('id')->all());
    }

    /**
     * Fixes the day the command runs on, so the number of days since the last completed week is always the same.
     *
     * @return Carbon The Monday of the week the command runs in
     */
    private function travelToWednesday(): Carbon
    {
        $monday = Carbon::today()->startOfWeek(Carbon::MONDAY);
        $this->travelTo($monday->copy()->addDays(2)->setTime(12, 0));

        return $monday;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createUser(array $attributes = []): User
    {
        $user = User::factory()->create();
        $user->forceFill($attributes)->save();

        return $this->createdUsers[] = $user;
    }

    private function createDungeonRoute(?int $dungeonId = null): DungeonRoute
    {
        return $this->createdDungeonRoutes[] = DungeonRoute::factory()->create($dungeonId === null ? [] : ['dungeon_id' => $dungeonId]);
    }

    private function createUserDungeonView(int $userId, Carbon $createdAt): void
    {
        $this->createUserPageView($userId, Dungeon::class, self::DUNGEON_ID, Dungeon::PAGE_VIEW_SOURCE_VIEW_DUNGEON, $createdAt);
    }

    private function createUserPageView(int $userId, string $modelClass, int $modelId, int $source, Carbon $createdAt): void
    {
        $this->createdIds[] = PageView::forceCreate([
            'user_id'     => $userId,
            'model_id'    => $modelId,
            'model_class' => $modelClass,
            'session_id'  => 'test-session',
            'source'      => $source,
            'created_at'  => $createdAt,
            'updated_at'  => $createdAt,
        ])->id;
    }

    /**
     * @return array<int, array{0: string, 1: int, 2: int, 3: int}> Week start, dungeon ID, views and routes viewed
     */
    private function getWeeks(int $userId): array
    {
        return UserDungeonViewWeek::query()
            ->where('user_id', $userId)
            ->orderBy('week_start')
            ->orderByDesc('views')
            ->get()
            ->map(static fn(UserDungeonViewWeek $week): array => [$week->week_start->toDateString(), $week->dungeon_id, $week->views, $week->routes_viewed])
            ->all();
    }

    /**
     * @return array<int, array{0: string, 1: int}> Week start and views
     */
    private function getWeekViews(int $userId): array
    {
        return array_map(static fn(array $week): array => [$week[0], $week[2]], $this->getWeeks($userId));
    }

    private function createPageView(int $modelId, ?int $source, Carbon $createdAt): PageView
    {
        $pageView = PageView::forceCreate([
            'user_id'     => -1,
            'model_id'    => $modelId,
            'model_class' => 'TestModel',
            'session_id'  => 'test-session',
            'source'      => $source,
            'created_at'  => $createdAt,
            'updated_at'  => $createdAt,
        ]);

        $this->createdIds[] = $pageView->id;

        return $pageView;
    }

    private function getViews(int $modelId, int $source, Carbon $day): ?int
    {
        return PageViewCount::query()
            ->where('model_class', 'TestModel')
            ->where('model_id', $modelId)
            ->where('source', $source)
            ->whereDate('viewed_on', $day->toDateString())
            ->value('views');
    }
}
