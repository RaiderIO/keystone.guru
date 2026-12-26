<?php

use App\Models\AffixGroup\AffixGroup;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\Season;
use App\Service\DungeonRoute\DungeonRouteAuthorCharacterPageResolver;
use Illuminate\Support\Collection;

/**
 * @var GameVersion                   $gameVersion
 * @var Season|null                   $season
 * @var string                        $title
 * @var string|null                   $link
 * @var array<string, string>|null    $linkOptions
 * @var int                           $cols
 * @var Collection<int, DungeonRoute> $dungeonroutes
 * @var AffixGroup                    $currentAffixGroup
 * @var DungeonRouteAuthorCharacterPageResolver|null $authorCharacterResolver Set when the page has more than one panel.
 */

$dungeon          ??= null;
$season           ??= null;
$cols             ??= 4;
$showMore         ??= false;
$loadMore         ??= false;
$showDungeonImage ??= false;
$affixgroup       ??= null;
$cache            ??= true;
$linkOptions      ??= [];
$authorCharacterResolver ??= null;
?>
<div class="discover_panel px-xl-2">
    <div class="row mt-4">
        <div class="col-xl">
            <h2 class="text-center">
                @isset($link)
                    <a href="{{ $link }}" {!! implode(' ', array_map(function ($key, $value) {
                        return sprintf('%s="%s"', $key, $value);
                    }, array_keys($linkOptions), $linkOptions)) !!}>
                        {{ $title }}
                        @if((parse_url($link)['host'] ?? '') !== parse_url(config('app.url'))['host'])
                            <i class="fas fa-external-link-alt"></i>
                        @endif
                    </a>
                @else
                    {{ $title }}
                @endisset
            </h2>
            @if($affixgroup !== null)
                <div class="row mb-2">
                    <div class="col-8 offset-2">
                        @include('common.affixgroup.affixgroup', [
                            'affixgroup' => $affixgroup,
                            'cols' => 1,
                            'center' => true,
                            'isFirst' => true
                        ])
                    </div>
                </div>
            @endisset
            <div id="category_route_list">
                @include('common.dungeonroute.cardlist', [
                    'cols' => $cols,
                    'currentAffixGroup' => $currentAffixGroup,
                    'affixgroup' => $affixgroup,
                    'dungeonroutes' => $dungeonroutes,
                    'showDungeonImage' => $showDungeonImage,
                    'cache' => $cache,
                    'authorCharacterResolver' => $authorCharacterResolver,
                ])
            </div>
        </div>
    </div>

    @if($showMore)
        <div class="row mt-4">
            <div class="col-xl text-center">
                <a href="{{ $link }}">
                    >> {{ __('view_dungeonroute.discover.panel.show_more') }}
                </a>
            </div>
        </div>
    @endif

    @if($loadMore)
        @include('common.search.loadmore', [
            'category' => $category,
            'gameVersion' => $gameVersion,
            'dungeon' => $dungeon,
            'season' => $season,
            'shownDungeonRoutes' => $dungeonroutes,
            'routeListContainerSelector' => '#category_route_list',
        ])
    @endif
</div>
