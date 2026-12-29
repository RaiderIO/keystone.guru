<?php

use App\Models\AffixGroup\AffixGroup;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Expansion;
use App\Models\GameVersion\GameVersion;
use App\Models\Season;
use App\Repositories\Interfaces\UserCharacterBestRunRepositoryInterface;
use App\Service\UserCharacter\UserCharacterScoreServiceInterface;
use App\Service\DungeonRoute\DungeonRouteAuthorCharacterPageResolver;
use App\Service\View\RequestViewContextInterface;
use Illuminate\Support\Collection;

/**
 * @var GameVersion                   $currentUserGameVersion
 * @var GameVersion                   $gameVersion
 * @var Expansion|null                $expansion
 * @var Season|null                   $season
 * @var Collection<int, Dungeon>      $gridDungeons
 * @var array{popular: Collection<array-key, Collection<int, DungeonRoute>>, new: Collection<int, DungeonRoute>} $dungeonroutes
 * @var AffixGroup                    $currentAffixGroup
 */

$season ??= null;
$expansion ??= null;

// One lookup for both panels together
$authorCharacterResolver = new DungeonRouteAuthorCharacterPageResolver(
    app(UserCharacterBestRunRepositoryInterface::class),
    app(UserCharacterScoreServiceInterface::class),
    $dungeonroutes['popular']->toBase()->concat($dungeonroutes['new']),
    app(RequestViewContextInterface::class)->isBattleNetCharactersActive(),
);

$pageTitle = match (true) {
    $expansion !== null && $season !== null => __('view_dungeonroute.discover.discover.title_named', [
        'name' => __('seasons.name_med', ['expansion' => __($expansion->name), 'season' => $season->index]),
    ]),
    $expansion !== null => __('view_dungeonroute.discover.discover.title_named', ['name' => __($expansion->name)]),
    $season !== null    => __('view_dungeonroute.discover.discover.title_named', ['name' => $season->name]),
    default             => __('view_dungeonroute.discover.discover.title'),
};
// The heading stands next to breadcrumbs that say which expansion the season is of, a search result does not
$linkPreviewName = match (true) {
    $season !== null    => $season->name_long,
    $expansion !== null => __($expansion->name),
    default             => __($gameVersion->name),
};
$linkPreviewTitle = __('view_dungeonroute.discover.discover.title_named', ['name' => $linkPreviewName]);
?>
@extends('layouts.sitepage', [
    'rootClass' => 'discover col-xl-8 offset-xl-2',
    'disableDefaultRootClasses' => true,
    'breadcrumbs' => $breadcrumbs,
    'breadcrumbsParams' => $breadcrumbsParams,
    'title' => $linkPreviewTitle,
])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => $linkPreviewTitle,
        'description' => __('view_dungeonroute.discover.discover.linkpreview_description', ['name' => $linkPreviewName]),
    ])
@endsection

@section('header-title', $pageTitle)
@include('common.general.inline', ['path' => 'dungeonroute/discover/discover'])

@section('content')
    @include('dungeonroute.discover.wallpaper', ['expansion' => $expansion, 'gameVersion' => $gameVersion])

    <div class="discover_panel px-xl-2">
        @include('common.dungeon.griddiscover', [
            'gameVersion' => $gameVersion,
            'dungeons' => $gridDungeons,
            'colCount' => 4,
            'links' => $gridDungeons->mapWithKeys(function(Dungeon $dungeon) use($gameVersion) {
                return [$dungeon->key => route('dungeonroutes.discoverdungeon', ['gameVersion' => $gameVersion, 'dungeon' => $dungeon->slug])];
            }),
        ])
    </div>

    @include('dungeonroute.discover.panel', [
        'gameVersion' => $gameVersion,
        'title' => __('view_dungeonroute.discover.discover.popular'),
        'link' => $season !== null ?
            route('dungeonroutes.season.popular', ['gameVersion' => $gameVersion, 'season' => $season->index]) :
            route('dungeonroutes.popular', ['gameVersion' => $gameVersion]),
        'currentAffixGroup' => $currentAffixGroup,
        'dungeonroutes' => $dungeonroutes['popular'],
        'showMore' => $dungeonroutes['popular']->count() >= config('keystoneguru.discover.limits.overview'),
        'showDungeonImage' => true,
        'authorCharacterResolver' => $authorCharacterResolver,
    ])

    @if( !$adFree && !$isMobile)
        <div align="center" class="mt-4">
            @include('common.thirdparty.adunit', ['id' => 'site_middle_discover', 'type' => 'header_middle', 'reportAdPosition' => 'top-right'])
        </div>
    @endif

    @include('dungeonroute.discover.panel', [
        'gameVersion' => $gameVersion,
        'title' => __('view_dungeonroute.discover.discover.newly_published_routes'),
        'link' => isset($season) ?
            route('dungeonroutes.season.new', ['gameVersion' => $gameVersion, 'season' => $season->index]) :
            route('dungeonroutes.new', ['gameVersion' => $gameVersion]),
        'currentAffixGroup' => $currentAffixGroup,
        'dungeonroutes' => $dungeonroutes['new'],
        'showMore' => $dungeonroutes['new']->count() >= config('keystoneguru.discover.limits.overview'),
        'showDungeonImage' => true,
        'authorCharacterResolver' => $authorCharacterResolver,
        'cache' => false,
    ])

    @component('common.general.modal', ['id' => 'userreport_dungeonroute_modal'])
        @include('common.modal.userreport.dungeonroute')
    @endcomponent
@endsection
