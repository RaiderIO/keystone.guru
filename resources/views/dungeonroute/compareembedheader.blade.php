<?php

use App\Http\Requests\DungeonRoute\DungeonRouteCompareFormRequest;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use Illuminate\Support\Collection;

/**
 * @var Dungeon                       $dungeon
 * @var Floor                         $floor
 * @var Collection<int, DungeonRoute> $dungeonRoutes
 * @var list<string>                  $hiddenRouteKeys
 * @var array<string, mixed>          $embedOptions
 */

$compact    = $embedOptions['style'] === 'compact';
$title      = __('view_dungeonroute.compareembed.header_title', [
    'count'   => $dungeonRoutes->count(),
    'dungeon' => __($dungeon->name),
]);
$compareUrl = route('dungeonroute.compare.floor', array_merge([
    'dungeon'    => $dungeon,
    'routeKeys'  => $dungeonRoutes->pluck('public_key')->implode(DungeonRouteCompareFormRequest::ROUTE_KEY_SEPARATOR),
    'floorIndex' => $floor->index,
], empty($hiddenRouteKeys) ? [] : [
    DungeonRouteCompareFormRequest::HIDDEN_QUERY_PARAMETER => implode(DungeonRouteCompareFormRequest::ROUTE_KEY_SEPARATOR, $hiddenRouteKeys),
]));
?>
<header class="{{ $compact ? 'header_embed_compact px-0 px-md-2' : 'header_embed_regular p-2' }}"
        style="
        @if($embedOptions['headerBackgroundColor'] !== null)
            background-color: {{ $embedOptions['headerBackgroundColor'] }};
        @else
            background-image: url({{ $dungeon->getImageUrl() }}); background-size: cover;
        @endif
        ">
    <div class="row g-0 {{ $compact ? 'py-2 flex-nowrap overflow-hidden' : '' }}">
        @if($compact)
            @include('common.embed.header.compact.logo')
        @else
            <div class="col-auto pe-1 d-flex align-items-center" style="height: 44px;">
                <a href="{{ route('home') }}" target="_blank">
                    <img src="{{ ksgAssetImage('logo/logo_and_text.webp') }}" class="header_embed_regular_logo"
                         alt="{{ config('app.name') }}">
                </a>
            </div>
        @endif

        <div class="col px-1 d-flex align-items-center overflow-hidden {{ $compact ? 'd-none d-md-flex' : '' }}"
             style="height: {{ $compact ? 36 : 44 }}px;">
            <{{ $compact ? 'h5' : 'h4' }} class="mb-0 text-truncate">
                <a class="text-white" href="{{ $compareUrl }}" target="_blank">{{ $title }}</a>
            </{{ $compact ? 'h5' : 'h4' }}>
        </div>
        @if($compact)
            <?php // Fills the row on narrow screens, where the title is hidden ?>
            <div class="col px-0 d-md-none"></div>
        @endif

        <div class="col-auto px-1">
            <?php // The option is a placeholder, since the selectpicker complains about an empty select ?>
            @if($embedOptions['show']['floorSelection'])
                {{ html()->select('map_floor_selection_dropdown', [__('view_dungeonroute.compareembed.select_floor')], 1)->id('map_floor_selection_dropdown')->class('form-control selectpicker') }}
            @endif
        </div>
        <div class="col-auto ps-1 {{ $compact ? 'd-none d-sm-block' : '' }}">
            <a class="btn btn-primary h-100 text-nowrap" href="{{ $compareUrl }}" target="_blank">
                <i class="fas fa-external-link-alt"></i> {{ __('view_dungeonroute.compareembed.view_compare') }}
            </a>
        </div>
    </div>
</header>
