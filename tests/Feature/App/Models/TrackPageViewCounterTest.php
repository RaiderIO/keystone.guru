<?php

namespace Tests\Feature\App\Models;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Interfaces\TracksPageViewInterface;
use App\Models\PageView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The counters and the last access stamp that a counted view writes on the viewed route or dungeon.
 */
#[Group('PageView')]
#[Group(Tier::FULL)]
final class TrackPageViewCounterTest extends PublicTestCase
{
    use CreatesDungeon;

    #[Test]
    public function trackPageView_givenTwoRequestsThatLoadedTheSameRoute_countsBothViews(): void
    {
        $dungeonRoute = null;

        try {
            // Arrange
            $dungeonRoute = $this->createDungeonRoute();
            $first        = DungeonRoute::findOrFail($dungeonRoute->id);
            $second       = DungeonRoute::findOrFail($dungeonRoute->id);

            // Act
            $first->trackPageView(null, 'first-session', DungeonRoute::PAGE_VIEW_SOURCE_VIEW_ROUTE);
            $second->trackPageView(null, 'second-session', DungeonRoute::PAGE_VIEW_SOURCE_VIEW_ROUTE);

            // Assert
            $this->assertSame(2, $dungeonRoute->refresh()->views);
        } finally {
            $this->deleteWithPageViews($dungeonRoute);
        }
    }

    #[Test]
    public function trackPageView_givenTwoRequestsThatLoadedTheSameDungeon_countsBothViews(): void
    {
        $dungeon = $this->createDungeon();

        try {
            // Arrange
            $views  = (int)Dungeon::query()->whereKey($dungeon->id)->value('views');
            $first  = Dungeon::findOrFail($dungeon->id);
            $second = Dungeon::findOrFail($dungeon->id);

            // Act
            $first->trackPageView(null, 'first-session', Dungeon::PAGE_VIEW_SOURCE_VIEW_DUNGEON);
            $second->trackPageView(null, 'second-session', Dungeon::PAGE_VIEW_SOURCE_VIEW_DUNGEON);

            // Assert
            $this->assertSame($views + 2, (int)Dungeon::query()->whereKey($dungeon->id)->value('views'));
        } finally {
            $this->deletePageViews($dungeon);
        }
    }

    #[Test]
    public function trackPageView_givenRouteNotAccessedToday_countsAndStampsInOneUpdate(): void
    {
        $dungeonRoute = null;

        try {
            // Arrange
            $dungeonRoute = $this->createDungeonRoute();
            DungeonRoute::query()->whereKey($dungeonRoute->id)->toBase()->update([
                'last_accessed_at' => now()->subDay()->toDateTimeString(),
                'updated_at'       => now()->subWeek()->toDateTimeString(),
            ]);
            $updatedAt = $dungeonRoute->refresh()->updated_at->toDateTimeString();

            // Act
            DB::enableQueryLog();
            $dungeonRoute->trackPageView(null, 'session', DungeonRoute::PAGE_VIEW_SOURCE_VIEW_ROUTE);
            $updates = array_filter(
                array_column(DB::getQueryLog(), 'query'),
                static fn(string $query): bool => str_starts_with($query, 'update `dungeon_routes`'),
            );
            DB::disableQueryLog();

            // Assert
            $this->assertCount(1, $updates);
            $dungeonRoute->refresh();
            $this->assertSame(1, $dungeonRoute->views);
            $this->assertTrue($dungeonRoute->isAccessedToday());
            $this->assertSame($updatedAt, $dungeonRoute->updated_at->toDateTimeString());
        } finally {
            $this->deleteWithPageViews($dungeonRoute);
        }
    }

    #[Test]
    public function trackPageView_givenEmbedSource_countsTheEmbedWithoutStampingTheRoute(): void
    {
        $dungeonRoute = null;

        try {
            // Arrange
            $dungeonRoute = $this->createDungeonRoute();

            // Act
            $dungeonRoute->trackPageView(null, 'session', DungeonRoute::PAGE_VIEW_SOURCE_VIEW_EMBED);

            // Assert
            $dungeonRoute->refresh();
            $this->assertSame(1, $dungeonRoute->views_embed);
            $this->assertSame(0, $dungeonRoute->views);
            $this->assertNull($dungeonRoute->last_accessed_at);
        } finally {
            $this->deleteWithPageViews($dungeonRoute);
        }
    }

    #[Test]
    public function trackPageView_givenCounterUpdateFails_keepsNoPageView(): void
    {
        $dungeonRoute = null;

        try {
            // Arrange
            $dungeonRoute = $this->createDungeonRoute();
            DungeonRoute::updating(static fn() => throw new RuntimeException('The counter update failed'));

            // Act
            $message = null;

            try {
                $dungeonRoute->trackPageView(null, 'session', DungeonRoute::PAGE_VIEW_SOURCE_VIEW_ROUTE);
            } catch (RuntimeException $exception) {
                $message = $exception->getMessage();
            }

            // Assert
            $this->assertSame('The counter update failed', $message);
            $this->assertSame(0, $this->pageViews($dungeonRoute)->count());
        } finally {
            $this->deleteWithPageViews($dungeonRoute);
        }
    }

    private function createDungeonRoute(): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'expires_at'  => null,
            'views'       => 0,
            'views_embed' => 0,
        ])->refresh();
    }

    private function deleteWithPageViews(?DungeonRoute $dungeonRoute): void
    {
        if ($dungeonRoute === null) {
            return;
        }

        $this->deletePageViews($dungeonRoute);
        $dungeonRoute->delete();
    }

    private function deletePageViews(Model&TracksPageViewInterface $model): void
    {
        $this->pageViews($model)->delete();
    }

    /**
     * @return Builder<PageView>
     */
    private function pageViews(Model&TracksPageViewInterface $model): Builder
    {
        return PageView::query()->where('model_class', $model::class)->where('model_id', $model->getKey());
    }
}
