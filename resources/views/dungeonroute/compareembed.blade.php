<?php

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
 * @var array<string, mixed>          $embedOptions
 * @var MapContextDungeonRouteCompare $mapContext
 */
?>
@extends('layouts.map', [
    'showAds' => false,
    'custom' => true,
    'footer' => false,
    'header' => false,
    'title' => __('view_dungeonroute.compare.title', ['dungeon' => __($dungeon->name)]),
    'bodyClass' => 'overflow-hidden',
    'cookieConsent' => false,
])

@include('common.general.inline', ['path' => 'common/maps/embedmessageapi', 'options' => [
    'dependencies' => ['common/maps/map', 'common/maps/dungeonroutecompare'],
    'mdtStringCopyEnabled' => $dungeon->mdt_supported,
    'compareEnabled' => true,
]])

@include('common.general.inline', ['path' => 'common/maps/embedtopbar', 'options' => [
    'dependencies' => ['common/maps/map'],
    'switchDungeonFloorSelect' => '#map_floor_selection_dropdown',
    'defaultSelectedFloorId' => $floor->id,
    'mdtStringCopyEnabled' => false,
]])

@section('content')
    @include('dungeonroute.compareembedheader', [
        'dungeon' => $dungeon,
        'floor' => $floor,
        'dungeonRoutes' => $dungeonRoutes,
        'hiddenRouteKeys' => $hiddenRouteKeys,
        'embedOptions' => $embedOptions,
    ])

    <div class="wrapper embed_wrapper {{ $embedOptions['style'] }}">
        @include('common.maps.map', [
            'dungeon' => $dungeon,
            'mappingVersion' => $mappingVersion,
            'floor' => $floor,
            'mapBackgroundColor' => $embedOptions['mapBackgroundColor'],
            'embed' => true,
            'embedStyle' => $embedOptions['style'],
            'edit' => false,
            'echo' => false,
            'defaultZoom' => 1,
            'showAttribution' => false,
            'canvasEnemyRendererAllowed' => true,
            'mapContext' => $mapContext,
            'parameters' => $parameters,
            'show' => [
                'header' => false,
                'share' => [],
                'controls' => [
                    'pulls' => false,
                    'enemyInfo' => $embedOptions['show']['enemyInfo'],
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
                'enemyforcescheckpoint',
                'mountablearea',
                'floorunion',
                'floorunionarea',
                'playerposition',
            ],
        ])

        @include('common.maps.controls.dungeonroutecompare', [
            'hiddenRouteKeys' => $hiddenRouteKeys,
            'updateUrl' => false,
            'compact' => $embedOptions['style'] === 'compact',
            'showLegend' => $embedOptions['show']['legend'],
            'differences' => $embedOptions['show']['differences'],
        ])
    </div>
@endsection
