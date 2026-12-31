<?php
/**
 * @var GameVersion                   $gameVersion
 * @var Dungeon|null                  $dungeon
 * @var Season|null                   $season
 * @var string                        $category
 * @var Collection<int, DungeonRoute> $shownDungeonRoutes         The routes that are already in the list.
 * @var string                        $routeListContainerSelector
 */

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\Season;
use Illuminate\Support\Collection;

$dungeon ??= null;
$season  ??= null;
?>
@include('common.general.inline', ['path' => 'dungeonroute/discover/searchloadmore', 'options' => [
        'searchUrl' => route('ajax.dungeonroute.search.category', ['category' => $category]),
        'gameVersion' => $gameVersion,
        'dungeon' => $dungeon,
        'seasonId' => $season?->id,
        'shownPublicKeys' => $shownDungeonRoutes->pluck('public_key')->values(),
        'routeContainerListSelector' => $routeListContainerSelector,
        'routeLoadMoreSelector' => '#category_route_load_more',
        'loaderSelector' => '#category_route_load_more_loader',
        'loadMoreCount' => config('keystoneguru.discover.loadmore.count'),
    ]
])

<div id="category_route_load_more">

</div>

<div id="category_route_load_more_loader" class="text-center" style="display: none;">
    <i class="fas fa-stroopwafel fa-spin"></i> {{ __('view_common.dungeonroute.search.loadmore.loading') }}
</div>
