<?php

use App\Logic\Utils\HtmlSanitizer;
use App\Models\Affix;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\Laratrust\Role;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Season;
use App\Rules\VanityKeyRule;
use Illuminate\Support\Collection;

/**
 * @var DungeonRoute|null $dungeonroute
 * @var Season            $currentSeason
 * @var Season|null       $nextSeason
 * @var Collection<int, int> $seasonDungeonIds The dungeons that have key levels and affixes.
 * @var int               $routeKeyLevelFrom
 * @var int               $routeKeyLevelTo
 * @var GameVersion       $currentUserGameVersion
 * @var Dungeon           $currentDungeonContext
 * @var string            $idPrefix              Goes in front of every id of this form, for a page that holds more than one.
 */

$idPrefix ??= '';

$defaultSelectedAffixes = array_map(intval(...), array_values((array)old('route_select_affixes', [])));

// Make sure $model exists
$dungeonroute    ??= null;
$dungeonSelectId = sprintf('%sdungeon_id_select', $idPrefix);
$collapseId      = sprintf('%sadvanced_collapse', $idPrefix);
$routeSeason     = $dungeonroute?->getSeasonWithAffixGroups();
$seasonFieldsId  = sprintf('%sseason_fields', $idPrefix);
?>

@include('common.general.inline', ['path' => 'common/forms/createroute', 'options' => [
    'levelSelector' => sprintf('#%sdungeon_route_level', $idPrefix),
    'dungeonSelector' => sprintf('#%s', $dungeonSelectId),
    'currentSeason' => $currentSeason,
    'nextSeason' => $nextSeason,
    'seasonDungeonIds' => $seasonDungeonIds,
    'seasonFieldsSelector' => sprintf('#%s', $seasonFieldsId),
    'routeSeason' => $routeSeason?->only(['key_level_min', 'key_level_max']),
    'keyLevelMinDefault' => config('keystoneguru.keystone.levels.default_min'),
    'keyLevelMaxDefault' => config('keystoneguru.keystone.levels.default_max'),
    'levelFrom' => $dungeonroute?->level_min ?? $routeKeyLevelFrom,
    'levelTo' => $dungeonroute?->level_max ?? $routeKeyLevelTo,
]])

@if(!isset($dungeonroute))
    {{ html()->form('POST', route('dungeonroute.savenew'))->open() }}
@endisset

<div class="container">
    @if( !isset($dungeonroute) )
        @include('common.dungeon.select', ['id' => $dungeonSelectId, 'showAll' => false, 'showSeasons' => true, 'showSiegeWarning' => true, 'selected' => $currentDungeonContext->id])
    @else
        <input id="{{ $dungeonSelectId }}" type="hidden" value="{{ $dungeonroute->dungeon_id }}">
    @endif

    @include('common.team.select', ['id' => sprintf('%steam_id_select', $idPrefix), 'required' => false, 'selectedId' => $dungeonroute?->team_id])

    @include('common.dungeonroute.create.dungeondifficultyselect', [
        'id' => sprintf('%sdungeon_difficulty_select', $idPrefix),
        'dungeonSelectId' => $dungeonSelectId,
        'dungeonroute' => $dungeonroute
    ])

    @include('common.dungeonroute.create.dungeonstartselect', [
        'id' => sprintf('%sdungeon_start_id', $idPrefix),
        'dungeonSelectId' => $dungeonSelectId,
        'dungeonroute' => $dungeonroute
    ])


    <div class="mb-3">
        <label for="{{ $idPrefix }}dungeon_route_title">
            {{ __('view_common.forms.createroute.title') }}
            <i class="fas fa-info-circle" data-bs-toggle="tooltip" title="{{
            __('view_common.forms.createroute.title_title')
             }}"></i>
        </label>
        {{ html()->text('dungeon_route_title', $dungeonroute?->title ?? '')->id(sprintf('%sdungeon_route_title', $idPrefix))->class('form-control') }}
    </div>
    <?php // The user does not really know a description for his/her route when creating it, so hide it. It will be available from the route settings ?>
    @isset($dungeonroute)
        <div class="mb-3">
            <label for="{{ $idPrefix }}dungeon_route_description">
                {{ __('view_common.forms.createroute.description') }}
                <i class="fas fa-info-circle" data-bs-toggle="tooltip" title="{{
            __('view_common.forms.createroute.description_title')
             }}"></i>
            </label>
            {{ html()->textarea('dungeon_route_description', (new HtmlSanitizer())->toEditableText($dungeonroute->description))->id(sprintf('%sdungeon_route_description', $idPrefix))->class('form-control') }}
        </div>
    @endisset

    @if(isset($dungeonroute) && Auth::check() && Auth::user()->hasPatreonBenefit(PatreonBenefit::CUSTOM_URLS))
        <div class="mb-3">
            <label for="{{ $idPrefix }}dungeon_route_vanity_key">
                {{ __('view_common.forms.createroute.vanity_key') }}
                <i class="fas fa-info-circle" data-bs-toggle="tooltip" title="{{
            __('view_common.forms.createroute.vanity_key_title')
             }}"></i>
            </label>
            {{ html()->text('dungeon_route_vanity_key', $dungeonroute->vanity_key ?? '')->id(sprintf('%sdungeon_route_vanity_key', $idPrefix))->class('form-control')->placeholder($dungeonroute->public_key)
                ->data('vanity-key-min-length', VanityKeyRule::MIN_LENGTH)
                ->data('vanity-key-max-length', VanityKeyRule::MAX_LENGTH) }}
            <div class="invalid-feedback"></div>
        </div>
    @endif

    @if($currentUserGameVersion->has_seasons && ($dungeonroute === null || $seasonDungeonIds->contains($dungeonroute->dungeon_id)))
        <div id="{{ $seasonFieldsId }}">
            <div class="mb-3">
                <label for="{{ $idPrefix }}dungeon_route_level">
                    {{ __('view_common.forms.createroute.key_levels') }}
                    <i class="fas fa-info-circle" data-bs-toggle="tooltip"
                       title="{{ __('view_common.forms.createroute.key_levels_title') }}"></i>
                </label>
                {{ html()->text('dungeon_route_level', isset($dungeonroute) ? sprintf('%d;%d', $dungeonroute->level_min, $dungeonroute->level_max) ?? '' : sprintf('%d;%d', $routeKeyLevelFrom, $routeKeyLevelTo))->id(sprintf('%sdungeon_route_level', $idPrefix))->class('form-control')->style('display: none;') }}
            </div>

            <p>{{ __('view_common.forms.createroute.affixes') }} <span class="form-required">*</span></p>
            @include('common.group.affixes', [
                'id'               => sprintf('%sroute_select_affixes', $idPrefix),
                'inputName'        => 'route_select_affixes',
                'seasonalIndexId'  => sprintf('%sseasonal_index', $idPrefix),
                'dungeonroute'     => $dungeonroute ?? null,
                'dungeonSelector'  => sprintf('#%s', $dungeonSelectId),
                'defaultSelected'  => $defaultSelectedAffixes,
                ])
        </div>
    @endif

    @if(isset($dungeonroute))
            <?php
            $seasonalAffix         = $dungeonroute?->getSeasonalAffix()?->key;
            $canMigrateToEncrypted = $seasonalAffix === Affix::AFFIX_TORMENTED;
            $canMigrateToShrouded  = $seasonalAffix === Affix::AFFIX_ENCRYPTED;
            ?>
        @if($canMigrateToEncrypted || $canMigrateToShrouded)
                <?php $targetAffix = strtolower($canMigrateToEncrypted ? Affix::AFFIX_ENCRYPTED : Affix::AFFIX_SHROUDED); ?>
            <div class="mb-3">
                <div class="row">
                    <div class="col">
                        <form method="POST"
                              action="{{ route('dungeonroute.migrate', [
                                        'dungeon' => $dungeonroute->dungeon,
                                        'dungeonroute' => $dungeonroute,
                                        'title' => $dungeonroute->getTitleSlug(),
                                        'seasonalType' => $targetAffix,
                                    ]) }}">
                            @csrf
                            <button type="submit" class="btn btn-info">
                                {{ __('view_common.forms.createroute.migrate_to_seasonal_type', ['seasonalType' => __(sprintf('affixes.%s.name', $targetAffix))]) }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    @endisset

    <div class="mb-3">
        <div id="{{ $idPrefix }}advanced">
            <div class="card">
                <div class="card-header" id="{{ $idPrefix }}advanced_heading">
                    <h2 class="h5 mb-0">
                        <a href="#" class="btn btn-link" data-bs-toggle="collapse"
                           data-bs-target="#{{ $collapseId }}"
                           aria-expanded="false" aria-controls="{{ $collapseId }}">
                            {{ __('view_common.forms.createroute.advanced_options') }}
                        </a>
                    </h2>
                </div>

                <div id="{{ $collapseId }}" class="collapse"
                     aria-labelledby="{{ $idPrefix }}advanced_heading"
                     data-bs-parent="#{{ $idPrefix }}advanced">
                    <div class="card-body">

                        @include('common.dungeonroute.attributes', [
                            'id' => sprintf('%sattributes', $idPrefix),
                            'inputName' => 'attributes',
                            ])

                        <p>{{ __('view_common.forms.createroute.group_composition') }}</p>
                        <div class="mb-3">
                            @include('common.group.composition', [
                                'idPrefix'         => $idPrefix,
                                'collapseSelector' => sprintf('#%s', $collapseId),
                                'dungeonroute'     => $dungeonroute ?? null,
                                ])
                        </div>

                        @if(Auth::check() && Auth::user()->hasRole(Role::ROLE_ADMIN))
                            <h3>
                                {{ __('view_common.forms.createroute.admin') }}
                            </h3>
                            <div class="mb-3">
                                <div class="form-check">
                                    {{ html()->checkbox('demo', null, 1)->id(sprintf('%sdemo', $idPrefix))->class('form-check-input') }}
                                    {{ html()->label(__('view_common.forms.createroute.demo_route'), sprintf('%sdemo', $idPrefix))->class('form-check-label') }}
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if(!isset($dungeonroute))
        <div class="col-lg-12">
            <div class="mb-3">
                {{ html()->input('submit')->value(__('view_common.forms.createroute.create_route'))->class('btn btn-info col-md-auto') }}
            </div>
        </div>
    @endif
</div>

@if(!isset($dungeonroute))
    {{ html()->form()->close() }}
@else
    <div class="mb-3">
        <div id="save_route_settings" class="offset-xl-5 col-xl-2 btn btn-success">
            <i class="fas fa-save"></i> {{ __('view_common.forms.createroute.save_settings') }}
        </div>
        <div id="save_route_settings_saving" class="offset-xl-5 col-xl-2 btn btn-success disabled"
             style="display: none;">
            <i class="fas fa-circle-notch fa-spin"></i>
        </div>
    </div>
@endif
