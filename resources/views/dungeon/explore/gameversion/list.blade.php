<?php

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;

/**
 * @var GameVersion $gameVersion
 */
?>
@extends('layouts.sitepage', [
    'rootClass' => 'discover',
    'title' => __('view_dungeon.explore.gameversion.list.title'),
    'breadcrumbsParams' => [$gameVersion],
])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => __('view_dungeon.explore.gameversion.list.title'),
        'description' => __('view_dungeon.explore.gameversion.list.linkpreview_description'),
    ])
@endsection

@section('header-title', __('view_dungeon.explore.gameversion.list.header'))

@section('content')

    <div class="row mb-3">
        <div class="col">
            <p>
                {{ __('view_dungeon.explore.gameversion.list.description') }}
            </p>
        </div>
    </div>

    @include('common.dungeon.gridtabs', [
        'id' => 'explore_dungeon',
        'tabsId' => 'explore_dungeon_select_tabs',
        'route' => 'dungeon.explore.gameversion.view',
        'routeParams' => ['gameVersion' => $gameVersion],
    ])
@endsection
