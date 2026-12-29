<?php

use App\Service\View\RequestViewContextInterface;
use App\Logic\MapContext\Map\MapContextBase;
use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use Illuminate\Support\Facades\Auth;

/**
 * @var GameVersion    $gameVersion
 * @var Dungeon        $dungeon
 * @var Floor          $floor
 * @var MapContextBase $mapContext
 * @var array{maxRoutes: int, mappingVersionId: int, compareUrl: string, compareUrlRouteKeys: string, hiddenQueryParameter: string}|null $routeCompare
 */
?>
@extends('layouts.map', ['custom' => true, 'footer' => false, 'header' => false, 'title' => __('view_dungeon.dungeonroute.search.gameversion.dungeon.title', ['dungeon' => __($dungeon->name)])])
@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => __('view_dungeon.dungeonroute.search.gameversion.dungeon.title', ['dungeon' => __($dungeon->name)]),
        'description' => __('view_dungeon.dungeonroute.search.gameversion.dungeon.linkpreview_description', ['dungeon' => __($dungeon->name)]),
        'image' => $dungeon->getLinkPreviewImageUrl(),
    ])
@endsection

@section('content')
    <div class="wrapper">
        @include('common.maps.map', [
            'dungeon' => $dungeon,
            'mappingVersion' => $dungeon->getCurrentMappingVersion(app(RequestViewContextInterface::class)->getCurrentUserGameVersion(), Auth::user()),
            'floor' => $floor,
            'edit' => false,
            'echo' => false,
            'mapContext' => $mapContext,
            'headerTitle' => __('view_dungeon.dungeonroute.search.gameversion.dungeon.title', ['dungeon' => __($dungeon->name)]),
            'dungeonContextLinks' => $gameVersionDungeons->mapWithKeys(fn (Dungeon $dungeon) => [
                $dungeon->key => route('dungeon.dungeonroute.search.gameversion.dungeon', [
                    'gameVersion' => $gameVersion,
                    'dungeon' => $dungeon,
                ])
            ]),
            'show' => [
                'header' => true,
                'controls' => [
                    'view' => true,
                    'pulls' => false,
                    'dungeonRouteSearch' => true,
                    'enemyInfo' => true,
                ],
            ],
            'controlOptions' => [
                'dungeonRouteSearch' => [
                    'keyLevelMin' => $keyLevelMin,
                    'keyLevelMax' => $keyLevelMax,
                    'routeCompare' => $routeCompare,
                ],
            ],
            'hiddenMapObjectGroups' => [
                'floorunion',
                'floorunionarea',
                'playerposition',
            ],
        ])
    </div>
@endsection

