<?php

use App\Models\WalkGraph\WalkGraphLayerStyle;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;

/**
 * @var DungeonRoute         $dungeonroute
 * @var Floor                $floor
 * @var int                  $keyLevelMin
 * @var int                  $keyLevelMax
 * @var array<string, mixed> $parameters
 */

$dungeon = $dungeonroute->dungeon->load(['expansion', 'floors']);

$sandbox = $dungeonroute->isSandbox();

// The create route modal can be on the page as well, with the same form and the same ids
$settingsModalSelector = '#edit_route_settings_modal';
?>
@extends('layouts.map', ['title' => sprintf(__('view_dungeonroute.edit.title'), $dungeonroute->title)])

@include('common.general.inline', [
    'path' => 'dungeonroute/edit',
    'options' => [
        'dungeonroute' => $dungeonroute,
        'levelMin' => $keyLevelMin,
        'levelMax' => $keyLevelMax,
        'teamSelector' => sprintf('%s #team_id_select', $settingsModalSelector),
        'titleSelector' => sprintf('%s #dungeon_route_title', $settingsModalSelector),
        'descriptionSelector' => sprintf('%s #dungeon_route_description', $settingsModalSelector),
        'vanityKeySelector' => sprintf('%s #dungeon_route_vanity_key', $settingsModalSelector),
        'levelSelector' => sprintf('%s #dungeon_route_level', $settingsModalSelector),
        'attributesSelector' => sprintf('%s #attributes', $settingsModalSelector),
        'seasonalIndexSelector' => sprintf('%s #seasonal_index', $settingsModalSelector),
        'dungeonStartSelector' => sprintf('%s #dungeon_start_id', $settingsModalSelector),
        'teemingSelector' => sprintf('%s #teeming', $settingsModalSelector),
        'unlistedSelector' => sprintf('%s #unlisted', $settingsModalSelector),
        'demoSelector' => sprintf('%s #demo', $settingsModalSelector),
        'affixesSelector' => sprintf('%s #route_select_affixes', $settingsModalSelector),
        'factionSelector' => sprintf('%s #faction_id', $settingsModalSelector),
        'classSelector' => sprintf('%s select.classselect', $settingsModalSelector),
        'specializationSelector' => sprintf('%s select.specializationselect', $settingsModalSelector),
        'raceSelector' => sprintf('%s select.raceselect', $settingsModalSelector),
        'undoPartySelector' => sprintf('%s #reload_button', $settingsModalSelector),
        'saveSelector' => sprintf('%s #save_route_settings', $settingsModalSelector),
        'savingSelector' => sprintf('%s #save_route_settings_saving', $settingsModalSelector),
    ],
])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => sprintf(__('view_dungeonroute.edit.linkpreview_title'), $dungeonroute->title),
        'description' => !empty($dungeonroute->description) ?
            $dungeonroute->description :
            ($dungeonroute->isSandbox() ?
            sprintf(__('view_dungeonroute.edit.linkpreview_default_description_sandbox'), __($dungeonroute->dungeon->name)) :
            sprintf(__('view_dungeonroute.edit.linkpreview_default_description'), __($dungeonroute->dungeon->name), $dungeonroute->author->name)),
            'image' => $dungeonroute->dungeon->getLinkPreviewImageUrl(),
    ])
@endsection

@section('content')
    <div class="wrapper">
        @include('common.maps.map', [
            'dungeon' => $dungeon,
            'mappingVersion' => $dungeonroute->mappingVersion,
            'dungeonroute' => $dungeonroute,
            'edit' => true,
            'sandboxMode' => $sandbox,
            'walkGraphLayerStyle' => WalkGraphLayerStyle::Area->value,
            'floor' => $floor,
            'parameters' => $parameters,
            'show' => [
                'header' => true,
                'controls' => [
                    'draw' => true,
                    'pulls' => true,
                    'enemyInfo' => true,
                ],
                'share' => [
                    'link' => !$sandbox,
                    'embed' => !$sandbox,
                    'mdt-export' => $dungeon->mdt_supported,
                    'publish' => !$sandbox,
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
