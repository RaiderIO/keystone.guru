<?php

use App\Service\Mapping\Dtos\DungeonMappingProgress;
use Illuminate\Support\Collection;

/**
 * @var Collection<int, DungeonMappingProgress> $dungeonMappingProgress
 */
?>
@extends('layouts.sitepage', ['showLegalModal' => false, 'title' => __('view_misc.mapping.title')])

@section('header-title', __('view_misc.mapping.header'))

@section('content')
    <h2>{{ __('view_misc.mapping.enemy_forces_mapping_progress') }}</h2>
    <div class="row">
        <div class="col-lg-2 fw-bold">
            {{ __('view_misc.mapping.dungeon') }}
        </div>
        <div class="col-lg-4 fw-bold">
            {{ __('view_misc.mapping.enemy_forces_assigned') }}
        </div>
        <div class="col-lg-4 fw-bold">
            {{ __('view_misc.mapping.npcs_assigned_to_enemies') }}
        </div>
        <div class="col-lg-2 fw-bold">
            {{ __('view_misc.mapping.teeming') }}
        </div>
    </div>
    @foreach($dungeonMappingProgress as $progress)
        <div class="row">
            <div class="col-lg-2">
                {{ __($progress->dungeon->name) }}
            </div>
            <div class="col-lg-4">
                <div class="progress">
                    @php($percent = $progress->getEnemyForcesPercent())
                    <div class="progress-bar" style="width: {{ $percent }}%;" role="progressbar"
                         aria-valuenow="{{ $percent }}" aria-valuemin="0"
                         aria-valuemax="100">
                        <span class="text-start">
                        {{ __('view_misc.mapping.enemy_forces') . sprintf(' %s/%s %d%%', $progress->getNpcWithEnemyForcesCount(), $progress->npcCount, $percent) }}
                        </span>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="progress">
                    @php($percent = $progress->getEnemyWithNpcPercent())
                    <div class="progress-bar" style="width: {{ $percent }}%;" role="progressbar"
                         aria-valuenow="{{ $percent }}" aria-valuemin="0"
                         aria-valuemax="100">
                        <span class="text-start">
                        {{ __('view_misc.mapping.npcs_assigned') . sprintf(' %s/%s %d%%', $progress->getEnemyWithNpcCount(), $progress->enemyCount, $percent) }}
                        </span>
                    </div>
                </div>
            </div>
            <div class="col-lg-2">
                {{ html()->checkbox($progress->dungeon->key . '_teeming', $progress->hasEnemyOnlyVisibleTeeming, 1)->disabled() }}
            </div>
        </div>
    @endforeach
@endsection
