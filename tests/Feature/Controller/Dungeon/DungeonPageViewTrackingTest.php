<?php

namespace Tests\Feature\Controller\Dungeon;

use App\Models\Dungeon;
use App\Models\PageView;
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

    #[Test]
    #[DataProvider('page_givenAVisit_countsTheViewAfterTheResponse_dataProvider')]
    public function page_givenAVisit_countsTheViewAfterTheResponse(string $routeName, int $source): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(
            facadeEnabled: false,
            dungeonActive: true,
            requireDefaultFloor: true,
            shuffle: false,
            constraint: static fn(Builder $query) => $query->where('heatmap_enabled', 1),
        );
        $viewsBefore    = $dungeon->views;
        $lastPageViewId = (int)PageView::query()->max('id');
        $pageViews      = static fn(): Builder => PageView::query()
            ->where('id', '>', $lastPageViewId)
            ->where('model_class', Dungeon::class)
            ->where('model_id', $dungeon->id);
        $countBeforeResponse = null;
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
            $pageViews()->delete();
            Dungeon::query()->whereKey($dungeon->id)->toBase()->update(['views' => $viewsBefore]);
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
}
