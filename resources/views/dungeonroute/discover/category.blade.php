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
?>
@extends('layouts.sitepage', [
    'headerTitleHidden' => true,
    'rootClass' => 'discover col-xl-8 offset-xl-2',
    'disableDefaultRootClasses' => true,
    'title' => $title,
    'breadcrumbsParams' => [$gameVersion],
])

@section('header-title', $title)

@include('common.general.inline', ['path' => 'dungeonroute/discover/discover'])

@section('scripts')
    @parent

    @include('common.handlebars.affixgroups')
@endsection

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
