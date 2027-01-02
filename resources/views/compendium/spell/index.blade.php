<?php

use App\Models\Dungeon;
use App\Models\Npc\NpcClassification;
use Illuminate\Support\Collection;

/**
 * @var Dungeon                  $contextDungeon
 * @var Collection<int, Dungeon> $gameVersionDungeons
 * @var Collection<int, string>  $dungeonSlugsById
 */
?>
@extends('layouts.sitepage', [
    'title' => __('view_compendium.spell.index.title'),
    'dungeonContextLinks' => $gameVersionDungeons->mapWithKeys(fn (Dungeon $dungeon) => [
        $dungeon->key => route('spell.compendium.index.dungeon', ['dungeon' => $dungeon])
    ]),
])

@section('header-title')
    {{ __('view_compendium.spell.index.header') }}
@endsection

@section('lang-names', true)

@section('scripts')
    @parent

    @include('common.general.inline', ['path' => 'common/compendium/table', 'section' => false, 'options' => [
        'type' => 'spell',
        'tableSelector' => '#compendium_spell_table',
        'dungeonSelector' => '#compendium_filter_dungeon',
        'dungeonId' => $contextDungeon->id,
        'dungeonSlugsById' => $dungeonSlugsById,
        'searchUrl' => route('ajax.spell.compendium.search'),
        'dungeonBaseUrl' => sprintf('%s/dungeon', route('compendium.index')),
        'npcShowBaseUrl' => route('npc.compendium.index'),
        'spellShowBaseUrl' => route('spell.compendium.index'),
        'assetsBaseUrl' => config('keystoneguru.assets_base_url'),
        'bossIconUrl' => ksgAssetImage('mapicon/raid_marker_skull.png'),
        'bossClassificationIds' => [
            NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_BOSS],
            NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_FINAL_BOSS],
        ],
    ]])
@endsection

@section('content')
    @include('dungeonroute.discover.wallpaper', ['dungeon' => $contextDungeon])

    <div class="compendium_toolbar">
        <div class="compendium_toolbar_filter">
            @include('common.dungeon.select', [
                'id'          => 'compendium_filter_dungeon',
                'label'       => false,
                'showAll'     => false,
                'showSeasons' => true,
                'required'    => false,
                'selected'    => $contextDungeon->id,
            ])
        </div>
    </div>

    <div class="compendium_datatable">
        <table id="compendium_spell_table" class="tablesorter default_table compendium_table">
            <thead>
            <tr>
                <th width="25%">{{ __('view_compendium.spell.index.table_header_name') }}</th>
                <th width="25%">{{ __('view_compendium.spell.index.table_header_dungeons') }}</th>
                <th width="50%">{{ __('view_compendium.spell.index.table_header_used_by') }}</th>
            </tr>
            </thead>
        </table>
    </div>
@endsection
