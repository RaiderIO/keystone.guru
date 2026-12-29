<?php

use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\Dungeon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @var Dungeon                                                $contextDungeon
 * @var Carbon                                                 $date
 * @var Collection<int, CombatLogNpcEvent|CombatLogSpellEvent> $events
 * @var Collection<int, Dungeon>                               $gameVersionDungeons
 */

$titleParams = ['dungeon' => __($contextDungeon->name), 'date' => $date->format('F j, Y')];
$title       = __('view_compendium.activity.day.title', $titleParams);
?>
@extends('layouts.sitepage', [
    'breadcrumbsParams' => [$contextDungeon, $date],
    'title'             => $title,
    // To that dungeon's activity overview - the same day does not necessarily exist for it
    'dungeonContextLinks' => $gameVersionDungeons->mapWithKeys(fn (Dungeon $dungeon) => [
        $dungeon->key => route('compendium.activity', ['dungeon' => $dungeon])
    ]),
])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => $title,
        'description' => trans_choice('view_compendium.activity.day.linkpreview_description', $events->count(), $titleParams),
        'descriptionIsComplete' => true,
        'image' => $contextDungeon->getLinkPreviewImageUrl(),
    ])
@endsection

@section('header-title')
    {{ __('view_compendium.activity.day.header', ['date' => $date->format('F j, Y')]) }}
@endsection

@section('content')
    @include('compendium.activity.sections.event_list', [
        'events'         => $events,
        'date'           => $date->format('Y-m-d'),
        'contextDungeon' => $contextDungeon,
    ])
@endsection
