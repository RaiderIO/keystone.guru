<?php

use App\Models\AffixGroup\AffixGroup;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use Illuminate\Support\Collection;

/**
 * @var GameVersion                   $gameVersion
 * @var string                        $category
 * @var AffixGroup                    $currentAffixGroup
 * @var Collection<int, DungeonRoute> $dungeonroutes
 */

$affixgroup ??= null;

$linkPreviewTitle = __(sprintf('view_dungeonroute.discover.category.linkpreview_title_%s', $category), ['name' => __($gameVersion->name)]);
?>
@extends('layouts.sitepage', [
    'headerTitleHidden' => true,
    'rootClass' => 'discover col-xl-8 offset-xl-2',
    'disableDefaultRootClasses' => true,
    'title' => $linkPreviewTitle,
    'breadcrumbsParams' => [$gameVersion],
])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => $linkPreviewTitle,
        'description' => __(sprintf('view_dungeonroute.discover.category.linkpreview_description_%s', $category), ['name' => __($gameVersion->name)]),
    ])
@endsection

@section('header-title', $title)

@include('common.general.inline', ['path' => 'dungeonroute/discover/discover'])

@section('content')
    @include('dungeonroute.discover.wallpaper', ['gameVersion' => $gameVersion])

    @include('dungeonroute.discover.panel', [
        'gameVersion' => $gameVersion,
        'category' => $category,
        'title' => $title,
        'dungeonroutes' => $dungeonroutes,
        'currentAffixGroup' => $currentAffixGroup,
        'affixgroup' => $affixgroup,
        'showDungeonImage' => true,
        'loadMore' => $dungeonroutes->count() >= config('keystoneguru.discover.limits.category'),
    ])

    @component('common.general.modal', ['id' => 'userreport_dungeonroute_modal'])
        @include('common.modal.userreport.dungeonroute')
    @endcomponent
@endsection
