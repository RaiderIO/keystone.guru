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

$dungeon = $dungeonroute->dungeon->loadMissing(['expansion', 'floors']);

$sandbox = $dungeonroute->isSandbox();

// As common.modal.routesettings gives it to its form
$settingsIdPrefix = 'route_settings_';
?>
@extends('layouts.map', ['title' => sprintf(__('view_dungeonroute.edit.title'), $dungeonroute->title)])

@include('common.general.inline', [
    'path' => 'dungeonroute/edit',
    'options' => [
        'dungeonroute' => $dungeonroute,
        'levelMin' => $keyLevelMin,
        'levelMax' => $keyLevelMax,
        'teamSelector' => sprintf('#%steam_id_select', $settingsIdPrefix),
        'titleSelector' => sprintf('#%sdungeon_route_title', $settingsIdPrefix),
        'descriptionSelector' => sprintf('#%sdungeon_route_description', $settingsIdPrefix),
        'vanityKeySelector' => sprintf('#%sdungeon_route_vanity_key', $settingsIdPrefix),
        'levelSelector' => sprintf('#%sdungeon_route_level', $settingsIdPrefix),
        'attributesSelector' => sprintf('#%sattributes', $settingsIdPrefix),
        'seasonalIndexSelector' => sprintf('#%sseasonal_index', $settingsIdPrefix),
        'dungeonStartSelector' => sprintf('#%sdungeon_start_id', $settingsIdPrefix),
        'dungeonDifficultySelector' => sprintf('#%sdungeon_difficulty_select', $settingsIdPrefix),
        'demoSelector' => sprintf('#%sdemo', $settingsIdPrefix),
        'affixesSelector' => sprintf('#%sroute_select_affixes', $settingsIdPrefix),
        'factionSelector' => sprintf('#%sfaction_id', $settingsIdPrefix),
        'classSelector' => sprintf('#%scomposition select.classselect', $settingsIdPrefix),
        'specializationSelector' => sprintf('#%scomposition select.specializationselect', $settingsIdPrefix),
        'raceSelector' => sprintf('#%scomposition select.raceselect', $settingsIdPrefix),
        'undoPartySelector' => sprintf('#%sreload_button', $settingsIdPrefix),
        'saveSelector' => '#save_route_settings',
        'savingSelector' => '#save_route_settings_saving',
        'saveUrl' => route('api.dungeonroute.update', ['dungeonRoute' => $dungeonroute->public_key]),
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
