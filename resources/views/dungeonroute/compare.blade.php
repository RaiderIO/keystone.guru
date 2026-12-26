<?php

use App\Models\WalkGraph\WalkGraphLayerStyle;
use App\Logic\MapContext\Map\MapContextDungeonRouteCompare;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\Mapping\MappingVersion;
use Illuminate\Support\Collection;

/**
 * @var Dungeon                       $dungeon
 * @var MappingVersion                $mappingVersion
 * @var Floor                         $floor
 * @var Collection<int, DungeonRoute> $dungeonRoutes
 * @var list<string>                  $hiddenRouteKeys
 * @var array<string, mixed>          $parameters
 * @var MapContextDungeonRouteCompare $mapContext
 */

$title = __('view_dungeonroute.compare.title', ['dungeon' => __($dungeon->name)]);
?>
@extends('layouts.map', ['custom' => true, 'footer' => false, 'header' => false, 'title' => $title])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => $title,
        'description' => __('view_dungeonroute.compare.linkpreview_description', [
            'count' => $dungeonRoutes->count(),
            'dungeon' => __($dungeon->name),
        ]),
        'image' => $dungeon->getLinkPreviewImageUrl(),
    ])
@endsection

@section('content')
    <div class="wrapper">
        @include('common.maps.map', [
            'dungeon' => $dungeon,
            'mappingVersion' => $mappingVersion,
            'floor' => $floor,
            'edit' => false,
            'echo' => false,
            'canvasEnemyRendererAllowed' => true,
            'walkGraphLayerStyle' => WalkGraphLayerStyle::Area->value,
            'mapContext' => $mapContext,
            'parameters' => $parameters,
            'show' => [
                'header' => true,
                'controls' => [
                    'view' => true,
                    'pulls' => false,
                    'enemyInfo' => true,
                ],
            ],
            'hiddenMapObjectGroups' => [
                'arrow',
                'polygon',
                'maptext',
                'brushline',
                'path',
                'killzone',
                'killzonepath',
                'floorunion',
                'floorunionarea',
                'playerposition',
            ],
        ])

        @include('common.maps.controls.dungeonroutecompare', [
            'hiddenRouteKeys' => $hiddenRouteKeys,
        ])
    </div>
@endsection
