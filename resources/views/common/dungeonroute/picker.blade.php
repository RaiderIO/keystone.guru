<?php
/**
 * A side drawer to pick routes and act on them in one go. The drawer knows nothing about the target: it
 * lists the source's routes through /ajax/routes within the locked constraints, hands the ticked routes to
 * the host page and, when it has an $actionUrl, sends them there first.
 *
 * @var string              $id                  Prefix for every element id of the drawer.
 * @var string              $title               The drawer's heading, naming the target.
 * @var string              $sourceScope         Where the routes come from: 'mine' (your own routes) or 'mine_without_team'
 *                                               (your own routes that are in no team yet, to add to $sourceTeam).
 * @var Team|null           $sourceTeam          The team 'mine_without_team' lists the routes for.
 * @var string              $action              What the confirm button does with the ticked routes: 'add' or 'delete'.
 * @var GameVersion|null    $lockedGameVersion   Only routes of this game version are listed; null lists every one.
 * @var Season|null         $lockedSeason        When set, only routes of this season and its dungeons are listed.
 * @var Dungeon|null        $preselectedDungeon  Dungeon the dungeon filter starts on; the user may change it.
 * @var array<int, string>  $existingPublicKeys  Routes already in the target: listed, but cannot be ticked.
 * @var int|null            $max                 Most routes the target may hold, null for no limit.
 * @var int|null            $maxPerDungeon       Most routes of one dungeon the target may hold, null for no limit.
 * @var array<string, int>  $existingDungeonIds  The dungeon of each route already in the target, by public key.
 * @var string|null         $actionUrl           Receives `{$actionFieldName}[]` holding the ticked public keys;
 *                                               null leaves acting on them entirely to the host page.
 * @var string              $actionFieldName
 * @var string|null         $openButtonSelector  Clicking any element matching this opens the drawer.
 *
 * Deleting also offers a tick box that ticks every route of the listed page at once.
 */

use App\Models\AffixGroup\AffixGroup;
use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use App\Repositories\Interfaces\Tags\TagRepositoryInterface;
use App\Service\Season\SeasonServiceInterface;

$action             ??= 'add';
$sourceScope        ??= 'mine';
$sourceTeam         ??= null;
$lockedGameVersion  ??= null;
$lockedSeason       ??= null;
$preselectedDungeon ??= null;
$existingPublicKeys ??= [];
$max                ??= null;
$maxPerDungeon      ??= null;
$existingDungeonIds ??= [];
$actionUrl          ??= null;
$actionFieldName    ??= 'dungeon_routes';
$openButtonSelector ??= null;

[$actionButtonClass, $actionMethod, $confirmsAction, $removesActedRoutes, $actedFieldName] = match ($action) {
    'add'    => ['btn-primary', 'POST', false, false, null],
    // Deleting is permanent, so the drawer asks once more before it sends anything; the deleted routes are
    // gone from the source, and the endpoint answers with the ones it really deleted
    'delete' => ['btn-danger', 'DELETE', true, true, 'dungeon_routes'],
    default  => throw new InvalidArgumentException(sprintf('Unknown route picker action %s', $action)),
};
$selectsPage = $action === 'delete';

[$sourceParameters, $sourceLabel] = match ($sourceScope) {
    'mine'              => [['mine' => 1], __('view_common.dungeonroute.picker.source_mine')],
    'mine_without_team' => $sourceTeam instanceof Team
        ? [
            ['team_public_key' => $sourceTeam->public_key, 'available' => 1],
            __('view_common.dungeonroute.picker.source_mine_without_team'),
        ]
        : throw new InvalidArgumentException('Route picker source scope mine_without_team needs a sourceTeam'),
    default             => throw new InvalidArgumentException(sprintf('Unknown route picker source scope %s', $sourceScope)),
};

$lockedParameters = $lockedGameVersion === null ? [] : ['game_version_id' => $lockedGameVersion->id];
$scopeLabels      = $lockedGameVersion === null ? [$sourceLabel] : [$sourceLabel, __($lockedGameVersion->name)];

if ($lockedSeason !== null) {
    $lockedParameters['season_id']   = $lockedSeason->id;
    $lockedParameters['dungeon_ids'] = $lockedSeason->dungeons->pluck('id')->all();
    $scopeLabels[]                   = $lockedSeason->name_long;

    $dungeonSelectOptions = [
        'dungeons'          => $lockedSeason->dungeons,
        'showAllOfGiven'    => true,
        'ignoreGameVersion' => true,
        'activeOnly'        => false,
        'selected'          => $preselectedDungeon->id ?? -1,
    ];
} else {
    // Without a locked game version every game version's dungeons are offered, matching what is listed, and
    // the filter starts on all of them instead of on the current season
    $dungeonSelectOptions = $lockedGameVersion === null
        ? ['ignoreGameVersion' => true, 'activeOnly' => false, 'selected' => -1]
        : ['selectGameVersion' => $lockedGameVersion];
    if ($preselectedDungeon !== null) {
        $dungeonSelectOptions['selected'] = $preselectedDungeon->id;
    }
}

$affixSeason = $lockedSeason ?? app(SeasonServiceInterface::class)->getCurrentSeason($userOrDefaultRegion);
$affixgroups = $affixSeason?->affixGroups()->with('affixes')->get() ?? collect();

/** @var User|null $viewer */
$viewer     = Auth::user();
$searchTags = $viewer !== null
    ? app(TagRepositoryInterface::class)->getPersonalRouteTags($viewer)
    : collect();

$dungeonSelectId      = sprintf('%s_dungeon', $id);
$affixSelectId        = sprintf('%s_affixes', $id);
$attributesSelectId   = sprintf('%s_attributes', $id);
$requirementsSelectId = sprintf('%s_requirements', $id);
$tagsSelectId         = sprintf('%s_tags', $id);

$inlineOptions = [
    'drawerSelector'             => sprintf('#%s', $id),
    'openButtonSelector'         => $openButtonSelector,
    'titleSearchSelector'        => sprintf('#%s_title_search', $id),
    'dungeonSelectSelector'      => sprintf('#%s', $dungeonSelectId),
    'affixSelectSelector'        => sprintf('#%s', $affixSelectId),
    'attributesSelectSelector'   => sprintf('#%s', $attributesSelectId),
    'requirementsSelectSelector' => sprintf('#%s', $requirementsSelectId),
    'tagsSelectSelector'         => sprintf('#%s', $tagsSelectId),
    'showTags'                   => $sourceScope === 'mine',
    'listSelector'               => sprintf('#%s_list', $id),
    'loadingSelector'            => sprintf('#%s_loading', $id),
    'emptySelector'              => sprintf('#%s_empty', $id),
    'clearFiltersSelector'       => sprintf('#%s_clear_filters', $id),
    'errorSelector'              => sprintf('#%s_error', $id),
    'previousSelector'           => sprintf('#%s_previous', $id),
    'nextSelector'               => sprintf('#%s_next', $id),
    'rangeSelector'              => sprintf('#%s_range', $id),
    'selectionSelector'          => sprintf('#%s_selection', $id),
    'fullSelector'               => sprintf('#%s_full', $id),
    'confirmButtonSelector'      => sprintf('#%s_confirm', $id),
    'selectPageSelector'         => $selectsPage ? sprintf('#%s_select_page', $id) : null,
    'statusSelector'             => sprintf('#%s_status', $id),
    'listUrl'                    => route('ajax.dungeonroute.list'),
    'pageSize'                   => 25,
    'sourceParameters'           => $sourceParameters,
    'lockedParameters'           => $lockedParameters,
    'existingPublicKeys'         => array_values($existingPublicKeys),
    'max'                        => $max,
    'maxPerDungeon'              => $maxPerDungeon,
    'existingDungeonIds'         => $existingDungeonIds,
    'actionKeyPrefix'            => sprintf('dungeonroute_picker_%s', $action),
    'actionUrl'                  => $actionUrl,
    'actionFieldName'            => $actionFieldName,
    'actionMethod'               => $actionMethod,
    'confirmsAction'             => $confirmsAction,
    'removesActedRoutes'         => $removesActedRoutes,
    'actedFieldName'             => $actedFieldName,
    'fallbackImageBaseUrl'       => trim(ksgAssetImage(), '/'),
    // The affix filter's options are decorated with their affix icons client side, the same way the
    // route table does it - the drawer carries the data so it survives being re-rendered
    'affixGroups'                => $affixgroups->mapWithKeys(static fn(AffixGroup $affixGroup): array => [
        $affixGroup->id => $affixGroup->affixes->map(static fn($affix): array => [
            'class' => $affix->image_name,
            'name'  => $affix->name,
        ])->all(),
    ])->all(),
];
?>
{{-- The data-inline-* attributes let a script activate the drawer again after swapping it into the page --}}
<div id="{{ $id }}" class="offcanvas offcanvas-end route_picker" tabindex="-1" aria-labelledby="{{ $id }}_title"
     data-inline-id="{{ $id }}" data-inline-path="common/dungeonroute/picker"
     data-inline-options="{{ json_encode($inlineOptions) }}">
    <div class="offcanvas-header border-bottom">
        <div class="min-w-0">
            <h2 id="{{ $id }}_title" class="offcanvas-title h5 mb-0">{{ $title }}</h2>
            <div class="small text-body-secondary">{{ implode(' · ', $scopeLabels) }}</div>
            @if($sourceScope === 'mine_without_team')
                <div class="small text-body-secondary mt-1">
                    <i class="fas fa-eye-slash" aria-hidden="true"></i>
                    {{ __('view_common.dungeonroute.picker.unpublished_team_note') }}
                </div>
            @endif
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"
                aria-label="{{ __('view_common.dungeonroute.picker.close') }}"></button>
    </div>

    <div class="offcanvas-body p-0">
        <div class="route_picker_filters border-bottom p-3">
            <div class="mb-3">
                <label for="{{ $id }}_title_search" class="form-label">
                    {{ __('view_common.dungeonroute.picker.title_search') }}
                </label>
                <input id="{{ $id }}_title_search" type="search" class="form-control" autocomplete="off"
                       placeholder="{{ __('view_common.dungeonroute.picker.title_search_placeholder') }}">
            </div>
            <div class="row g-0 mx-n1">
                @include('common.dungeonroute.tablefilters', [
                    'columnClass' => 'col-12 col-sm-6 px-1',
                    'dungeonSelectId' => $dungeonSelectId,
                    'affixSelectId' => $affixSelectId,
                    'attributesSelectId' => $attributesSelectId,
                    'requirementsSelectId' => $requirementsSelectId,
                    'tagsSelectId' => $tagsSelectId,
                    'affixgroups' => $affixgroups,
                    'searchTags' => $searchTags,
                    'showFavoriteRequirement' => Auth::check(),
                    'showTags' => $sourceScope === 'mine',
                    'dungeonSelectOptions' => $dungeonSelectOptions,
                ])
            </div>
        </div>

        <div class="route_picker_results" aria-busy="false">
            <p id="{{ $id }}_loading" class="route_picker_message text-body-secondary px-3 py-4 mb-0" hidden>
                <i class="fas fa-circle-notch fa-spin" aria-hidden="true"></i>
                {{ __('view_common.dungeonroute.picker.loading') }}
            </p>
            <div id="{{ $id }}_empty" class="route_picker_message text-body-secondary px-3 py-4" hidden>
                <p class="mb-2">{{ __('view_common.dungeonroute.picker.empty') }}</p>
                <button id="{{ $id }}_clear_filters" type="button" class="btn btn-sm btn-secondary" hidden>
                    <i class="fas fa-times" aria-hidden="true"></i> {{ __('view_common.dungeonroute.picker.clear_filters') }}
                </button>
            </div>
            <p id="{{ $id }}_error" class="route_picker_message text-danger px-3 py-4 mb-0" hidden>
                {{ __('view_common.dungeonroute.picker.load_failed') }}
            </p>
            @if($selectsPage)
                <div class="route_picker_select_page border-bottom" hidden>
                    <label class="route_picker_row_label d-flex align-items-center mb-0">
                        <span class="leaderboard_rank d-flex align-items-center justify-content-end">
                            <input id="{{ $id }}_select_page" type="checkbox"
                                   class="form-check-input route_picker_checkbox mt-0">
                        </span>
                        <span class="small">{{ __('view_common.dungeonroute.picker.select_page') }}</span>
                    </label>
                </div>
            @endif
            <ul id="{{ $id }}_list" class="list-unstyled route_picker_list mb-0"></ul>

            <nav class="d-flex align-items-center gap-2 px-3 py-2"
                 aria-label="{{ __('view_common.dungeonroute.picker.pagination') }}">
                <button id="{{ $id }}_previous" type="button" class="btn btn-sm btn-secondary route_picker_page_button"
                        disabled aria-disabled="true">
                    <i class="fas fa-chevron-left" aria-hidden="true"></i>
                    {{ __('view_common.dungeonroute.picker.previous') }}
                </button>
                <span id="{{ $id }}_range" class="small text-body-secondary mx-auto"></span>
                <button id="{{ $id }}_next" type="button" class="btn btn-sm btn-secondary route_picker_page_button"
                        disabled aria-disabled="true">
                    {{ __('view_common.dungeonroute.picker.next') }}
                    <i class="fas fa-chevron-right" aria-hidden="true"></i>
                </button>
            </nav>
        </div>
    </div>

    <div class="route_picker_footer border-top px-3 py-2">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <div class="me-auto small">
                <span id="{{ $id }}_selection"></span>
                <span id="{{ $id }}_full" class="route_picker_full text-warning" hidden></span>
            </div>
            <button type="button" class="btn btn-secondary" data-bs-dismiss="offcanvas">
                {{ __('view_common.dungeonroute.picker.cancel') }}
            </button>
            <button id="{{ $id }}_confirm" type="button" class="btn {{ $actionButtonClass }}" disabled>
                {{ __(sprintf('view_common.dungeonroute.picker.%s_none', $action)) }}
            </button>
        </div>
    </div>

    <div id="{{ $id }}_status" class="visually-hidden" role="status" aria-live="polite"></div>
</div>

@include('common.general.inline', ['path' => 'common/dungeonroute/picker', 'id' => $id, 'options' => $inlineOptions])
