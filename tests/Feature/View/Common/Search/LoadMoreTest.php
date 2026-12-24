<?php

namespace Tests\Feature\View\Common\Search;

use App\Models\GameVersion\GameVersion;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('View')]
#[Group(Tier::FULL)]
final class LoadMoreTest extends PublicTestCase
{
    #[Test]
    public function render_givenAnyCategory_passesTheSelectorOfItsHiddenLoaderToTheScript(): void
    {
        // Arrange
        $view = view('common.search.loadmore', [
            'category'                   => 'new',
            'gameVersion'                => GameVersion::firstOrFail(),
            'shownDungeonRoutes'         => collect(),
            'routeListContainerSelector' => '#category_route_list',
        ]);

        // Act
        $html    = '';
        $scripts = $view->render(static function ($view, string $contents) use (&$html): string {
            $html = $contents;

            return $view->getFactory()->getSections()['scripts'];
        });

        // Assert
        $this->assertMatchesRegularExpression('/"loaderSelector":"#category_route_load_more_loader"/', $scripts);
        $this->assertMatchesRegularExpression('/<div id="category_route_load_more_loader"[^>]*style="display: none;"/', $html);
    }
}
