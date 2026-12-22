<?php
/**
 * @var GameVersion $gameVersion
 * @var Dungeon     $dungeon
 * @var string      $category
 * @var int|null    $offset
 * @var string      $routeListContainerSelector
 */

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;

$dungeon ??= null;
?>
@include('common.general.inline', ['path' => 'dungeonroute/discover/searchloadmore', 'options' => [
        'category' => $category,
        'gameVersion' => $gameVersion,
        'dungeon' => $dungeon,
        'routeContainerListSelector' => $routeListContainerSelector,
        'routeLoadMoreSelector' => '#category_route_load_more',
        'loaderSelector' => '#category_route_load_more_loader',
        'loadMoreOffset' => $offset ?? 0,
        'loadMoreCount' => config('keystoneguru.discover.loadmore.count'),
    ]
])

<div id="category_route_load_more">

</div>

<div id="category_route_load_more_loader" class="text-center" style="display: none;">
    <i class="fas fa-stroopwafel fa-spin"></i> {{ __('view_common.dungeonroute.search.loadmore.loading') }}
</div>
