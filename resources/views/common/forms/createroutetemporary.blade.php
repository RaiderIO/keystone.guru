<?php

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Season;
use Illuminate\Support\Collection;

/**
 * @var Season      $currentSeason
 * @var Season|null $nextSeason
 * @var Collection<int, int> $seasonDungeonIds The dungeons that have key levels.
 * @var int         $routeKeyLevelFrom
 * @var int         $routeKeyLevelTo
 * @var GameVersion $currentUserGameVersion
 * @var Dungeon     $currentDungeonContext
 */

$dungeonSelectId = 'dungeon_id_select_temporary';
?>

@include('common.general.inline', ['path' => 'common/forms/createroutetemporary', 'options' => [
    'levelSelector' => '#temporary_dungeon_route_level',
    'dungeonSelector' => sprintf('#%s', $dungeonSelectId),
    'currentSeason' => $currentSeason,
    'nextSeason' => $nextSeason,
    'seasonDungeonIds' => $seasonDungeonIds,
    'seasonFieldsSelector' => '#temporary_season_fields',
    'keyLevelMinDefault' => config('keystoneguru.keystone.levels.default_min'),
    'keyLevelMaxDefault' => config('keystoneguru.keystone.levels.default_max'),
    'levelFrom' => $routeKeyLevelFrom,
    'levelTo' => $routeKeyLevelTo,
]])

{{ html()->form('POST', route('dungeonroute.temporary.savenew'))->open() }}
<div class="container">
    @if( !isset($model) )
        @include('common.dungeon.select', ['id' => $dungeonSelectId, 'showAll' => false, 'showSeasons' => true, 'selected' => $currentDungeonContext->id])
    @endif

    @if($currentUserGameVersion->has_seasons)
        <div id="temporary_season_fields" class="mb-3">
            <label for="temporary_dungeon_route_level">
                {{ __('view_common.forms.createroutetemporary.key_levels') }}
                <i class="fas fa-info-circle" data-bs-toggle="tooltip"
                   title="{{ __('view_common.forms.createroutetemporary.key_levels_title') }}"></i>
            </label>
            {{ html()->text('dungeon_route_level', sprintf('%d;%d', $routeKeyLevelFrom, $routeKeyLevelTo))->id('temporary_dungeon_route_level')->class('form-control')->style('display: none;') }}
        </div>
    @endif

    <div class="mb-3">
        <div class="text-info">
            @guest
                <i class="fas fa-info-circle"></i> {{ sprintf(
                    __('view_common.forms.createroutetemporary.unregistered_user_message'),
                    config('keystoneguru.sandbox_dungeon_route_expires_hours')
                    )
                }}
            @else
                <i class="fas fa-info-circle"></i> {{
            sprintf(
                __('view_common.forms.createroutetemporary.registered_user_message'),
                config('keystoneguru.sandbox_dungeon_route_expires_hours')
            )
                }}
            @endguest
        </div>
    </div>

    @include('common.dungeonroute.create.dungeondifficultyselect', [
        'id' => 'dungeon_difficulty_select_temporary',
        'dungeonSelectId' => $dungeonSelectId
    ])

    @include('common.dungeonroute.create.dungeonstartselect', [
        'id' => 'dungeon_start_id_temporary',
        'dungeonSelectId' => $dungeonSelectId
    ])

    <div class="col-lg-12">
        <div class="mb-3">
            {{ html()->input('submit')->value(__('view_common.forms.createroutetemporary.create_route'))->class('btn btn-info col-md-auto') }}
        </div>
    </div>
</div>

{{ html()->form()->close() }}
