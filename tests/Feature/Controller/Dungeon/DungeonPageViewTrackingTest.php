<?php

namespace Tests\Feature\Controller\Dungeon;

use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Models\PageView;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The explore and heatmap pages count the view of their dungeon once the response is sent.
 */
#[Group('Controller')]
#[Group('PageView')]
#[Group(Tier::FULL)]
final class DungeonPageViewTrackingTest extends PublicTestCase
{
    use ProvidesDungeon;

    private const string BROWSER_USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/139.0.0.0 Safari/537.36';

    private const string CRAWLER_USER_AGENT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

    #[Test]
    #[DataProvider('page_givenAVisit_countsTheViewAfterTheResponse_dataProvider')]
    public function page_givenAVisit_countsTheViewAfterTheResponse(string $routeName, int $source): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeonWithHeatmap();
        $viewsBefore                = $dungeon->views;
        $pageViews                  = $this->newPageViews($dungeon);
        $countBeforeResponse        = null;
        Event::listen(RequestHandled::class, static function () use (&$countBeforeResponse, $pageViews): void {
            $countBeforeResponse = $pageViews()->count();
        });

        try {
            // Act
            $response = $this->followingRedirects()->get(route($routeName, [
                'gameVersion' => $mappingVersion->gameVersion,
                'dungeon'     => $dungeon,
            ]));

            // Assert
            $response->assertOk();
            $this->assertSame(0, $countBeforeResponse);
            $this->assertSame([$source], $pageViews()->pluck('source')->all());
            $this->assertSame($viewsBefore + 1, $dungeon->refresh()->views);
        } finally {
            $this->restoreViews($dungeon, $viewsBefore, $pageViews);
        }
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function page_givenAVisit_countsTheViewAfterTheResponse_dataProvider(): array
    {
        return [
            'explore'       => ['dungeon.explore.gameversion.view', Dungeon::PAGE_VIEW_SOURCE_VIEW_DUNGEON],
            'explore embed' => ['dungeon.explore.gameversion.embed', Dungeon::PAGE_VIEW_SOURCE_VIEW_DUNGEON_EMBED],
            'heatmap'       => ['dungeon.heatmap.gameversion.view', Dungeon::PAGE_VIEW_SOURCE_VIEW_DUNGEON],
            'heatmap embed' => ['dungeon.heatmap.gameversion.embed', Dungeon::PAGE_VIEW_SOURCE_VIEW_DUNGEON_HEATMAP_EMBED],
        ];
    }

    #[Test]
    #[DataProvider('page_givenAVisit_countsTheViewAfterTheResponse_dataProvider')]
    public function page_givenACrawler_countsNoViewWhereABrowserCountsOne(string $routeName, int $source): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeonWithHeatmap();
        $viewsBefore                = $dungeon->views;
        $pageViews                  = $this->newPageViews($dungeon);
        $url                        = route($routeName, ['gameVersion' => $mappingVersion->gameVersion, 'dungeon' => $dungeon]);

        try {
            // Act
            $this->withHeader('User-Agent', self::CRAWLER_USER_AGENT)->followingRedirects()->get($url)->assertOk();
            $sourcesAfterCrawler = $pageViews()->pluck('source')->all();
            $viewsAfterCrawler   = $dungeon->refresh()->views;

            $this->withHeader('User-Agent', self::BROWSER_USER_AGENT)->followingRedirects()->get($url)->assertOk();
            $sourcesAfterBrowser = $pageViews()->pluck('source')->all();
            $viewsAfterBrowser   = $dungeon->refresh()->views;

            // Assert
            $this->assertSame([], $sourcesAfterCrawler);
            $this->assertSame($viewsBefore, $viewsAfterCrawler);
            $this->assertSame([$source], $sourcesAfterBrowser);
            $this->assertSame($viewsBefore + 1, $viewsAfterBrowser);
        } finally {
            $this->restoreViews($dungeon, $viewsBefore, $pageViews);
        }
    }

    #[Test]
    #[DataProvider('viewDungeonFloor_givenAFloorThatDoesNotExist_countsOnlyThePageItRedirectsTo_dataProvider')]
    public function viewDungeonFloor_givenAFloorThatDoesNotExist_countsOnlyThePageItRedirectsTo(string $routeName): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeonWithHeatmap();
        $viewsBefore                = $dungeon->views;
        $pageViews                  = $this->newPageViews($dungeon);
        $url                        = route($routeName, ['gameVersion' => $mappingVersion->gameVersion, 'dungeon' => $dungeon, 'floorIndex' => 99]);

        try {
            // Act
            $target             = (string)$this->get($url)->assertRedirect()->headers->get('Location');
            $countAfterRedirect = $pageViews()->count();
            $this->get($target)->assertOk();
            $countAfterTarget = $pageViews()->count();

            // Assert
            $this->assertSame(0, $countAfterRedirect);
            $this->assertSame(1, $countAfterTarget);
        } finally {
            $this->restoreViews($dungeon, $viewsBefore, $pageViews);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function viewDungeonFloor_givenAFloorThatDoesNotExist_countsOnlyThePageItRedirectsTo_dataProvider(): array
    {
        return [
            'explore' => ['dungeon.explore.gameversion.view.floor'],
            'heatmap' => ['dungeon.heatmap.gameversion.view.floor'],
        ];
    }

    /**
     * @return array{Dungeon, MappingVersion}
     */
    private function findDungeonWithHeatmap(): array
    {
        return $this->findDungeon(
            facadeEnabled: false,
            dungeonActive: true,
            requireDefaultFloor: true,
            shuffle: false,
            constraint: static fn(Builder $query) => $query->where('heatmap_enabled', 1),
        );
    }

    /**
     * @return Closure(): Builder<PageView> Queries the views of the dungeon that were counted after this call
     */
    private function newPageViews(Dungeon $dungeon): Closure
    {
        $lastPageViewId = (int)PageView::query()->max('id');

        return static fn(): Builder => PageView::query()
            ->where('id', '>', $lastPageViewId)
            ->where('model_class', Dungeon::class)
            ->where('model_id', $dungeon->id);
    }

    /**
     * @param Closure(): Builder<PageView> $pageViews
     */
    private function restoreViews(Dungeon $dungeon, int $views, Closure $pageViews): void
    {
        $pageViews()->delete();
        Dungeon::query()->whereKey($dungeon->id)->toBase()->update(['views' => $views]);
    }
}
