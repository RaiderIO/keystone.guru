<?php
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;

/**
 * @var bool         $showAds
 * @var bool         $edit
 * @var DungeonRoute $model
 * @var Dungeon      $dungeon
 * @var bool         $embed
 * @var string       $embedStyle
 * @var bool         $isMobile
 * @var integer      $defaultState
 * @var bool         $hideOnMove
 * @var bool         $showAllEnabled
 */

// By default, show it if we're not mobile, but allow overrides

$pullsSidebarState      = (int)($_COOKIE['pulls_sidebar_state'] ?? 1);
$defaultState           ??= $isMobile ? 0 : $pullsSidebarState;
$shouldShowPullsSidebar = $defaultState === 1;
$hideOnMove             ??= $isMobile;
$showAds                ??= true;
$clickHints             = [
    __('view_common.maps.controls.pulls.click_enemy_hint'),
    __('view_common.maps.controls.pulls.shift_click_enemy_hint'),
    __('view_common.maps.controls.pulls.ctrl_click_enemy_hint'),
];
$shortcutHints          = [...$clickHints, __('view_common.maps.controls.pulls.cycle_pulls_hotkey_title')];
?>
@include('common.general.inline', ['path' => 'common/maps/killzonessidebar', 'options' => [
    'stateCookie' => 'pulls_sidebar_state',
    'defaultState' => $defaultState,
    'hideOnMove' => $hideOnMove,
    'dependencies' => ['common/maps/map'],
    // Mobile sidebar options
    'sidebarSelector' => '#pulls_sidebar',
    'sidebarToggleSelector' => '#pulls_sidebar_trigger',
    'sidebarScrollSelector' => '#pulls_sidebar .data_container',
    'anchor' => 'right',
    'newKillZoneSelector' => '#new_pull_btn',
    'killZonesContainerSelector' => '#killzones_container',
    'killZonesPullsSettingsMapNumberStyleSelector' => '#killzones_pulls_settings_map_number_style',
    'killZonesPullsSettingsNumberStyleSelector' => '#killzones_pulls_settings_number_style',
    'killZonesPullsSettingsDeleteAllSelector' => '#killzones_pulls_settings_delete_all',
    'killZonesPullsSettingsPullsSidebarFloorSwitchVisibilitySelector' => '#pulls_sidebar_floor_switch_visibility',
    'edit' => $edit
]])

<nav id="pulls_sidebar"
     class="route_sidebar top right row g-0 map_fade_out
             {{ $embed ? 'embed' : '' }}
             {{ $embedStyle }}
     {{ $isMobile ? 'mobile' : '' }}
     {{ $shouldShowPullsSidebar ? 'active' : '' }}
     {{ $showAds ? 'ad_loaded' : '' }}
         ">
    <div class="{{ $edit ? 'edit' : '' }} bg-header">
        <div id="pulls_sidebar_trigger" class="handle" data-bs-toggle="tooltip">
            <i class="fas {{ $shouldShowPullsSidebar ? 'fa-arrow-right' : 'fa-arrow-left' }}"></i>
        </div>

        @if($edit)
            @include('common.maps.controls.pullsworkbench')
        @endif

        <?php
        // We don't want the enemy forces code for $embedding - that's true. BUT if we have a speedrun enabled we do not show
        // the enemy forces, so then we DO want to have this executed to add the speedrun npcs in that scenario.
        ?>
        @if(!$embed || $dungeon->speedrun_enabled)
            @if($edit)
                <div class="p-1">
                    <div class="row pe-2 mb-2 g-0">
                        <div class="col-auto" data-bs-toggle="tooltip"
                             title="{{ __('view_common.maps.controls.pulls.settings_title') }}">
                            <button class="btn btn-info w-100" data-bs-toggle="modal" data-bs-target="#map_settings_modal">
                                <i class='fas fa-cog'></i>
                            </button>
                        </div>
                        <div class="col ps-2 pe-2">
                            <div id="killzones_new_pull" class="btn btn-success w-100">
                                <i class="fas fa-plus"></i> {{__('view_common.maps.controls.pulls.new_pull')}}
                            </div>
                        </div>
                        <div class="col-auto" data-bs-toggle="tooltip"
                             title="{{ __('view_common.maps.controls.pulls.delete_all_pulls_title') }}">
                            <button id="killzones_pulls_settings_delete_all" class="btn btn-danger w-100">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="row g-0">
                    <div class="col">
                        @if( $dungeon->speedrun_enabled )
                            @include('common.maps.controls.dungeonspeedrunrequirednpcs', ['edit' => true, 'showAllEnabled' => $showAllEnabled])
                            <hr class="my-2">
                        @else
                            <div id="edit_route_enemy_forces_container"></div>
                        @endif
                    </div>
                    <div id="killzones_shortcuts" class="col-auto ps-2 pe-2 d-flex align-items-center"
                         data-bs-toggle="tooltip" data-bs-html="true" data-bs-custom-class="pull_shortcuts_tooltip"
                         aria-label="{{ implode('. ', $shortcutHints) }}"
                         title="{{ implode('<br>', array_map('e', $shortcutHints)) }}">
                        <i class="fas fa-keyboard"></i>
                    </div>
                </div>
            @else
                <div class="row p-1 pe-2 mb-2 g-0">
                    <div class="col-auto" data-bs-toggle="tooltip"
                         title="{{ __('view_common.maps.controls.pulls.settings_title') }}">
                        <button class="btn btn-info w-100" data-bs-toggle="modal" data-bs-target="#map_settings_modal">
                            <i class='fas fa-cog'></i>
                        </button>
                    </div>
                    <div class="col">
                        @if( $dungeon->speedrun_enabled )
                            @include('common.maps.controls.dungeonspeedrunrequirednpcs', ['edit' => false, 'showAllEnabled' => $showAllEnabled])
                        @else
                            <div id="edit_route_enemy_forces_container" class="pt-1"></div>
                        @endif
                    </div>
                    <div class="col-auto ps-2 d-flex align-items-center" data-bs-toggle="tooltip"
                         title="{{ __('view_common.maps.controls.pulls.cycle_pulls_hotkey_title') }}">
                        <i class="fas fa-keyboard"></i>
                    </div>
                </div>
            @endif
        @endif

        <div class="data_container {{ $dungeon->speedrun_enabled ? 'has_speedrun' : '' }}" data-simplebar>

            <div id="killzones_loading" class="row g-0">
                <div class="col text-center">
                    <h5>{{ __('view_common.maps.controls.pulls.loading') }}</h5>
                </div>
            </div>
            <div id="killzones_description_container" class="row g-0 pb-2" style="display: none;">
                <div class="col px-2">
                    <span id="killzones_description">

                    </span>
                </div>
            </div>
            <div id="killzones_no_pulls" class="row g-0" style="display: none;">
                <div class="col text-center">
                    <h5>
                        @if($edit)
                            {{ __('view_common.maps.controls.pulls.no_pulls_created_edit') }}
                        @else
                            {{ __('view_common.maps.controls.pulls.no_pulls_created_view') }}
                        @endif
                    </h5>
                    @if($edit && !$isMobile)
                        <ul id="killzones_no_pulls_hints" class="list-unstyled small mb-2">
                            @foreach($clickHints as $clickHint)
                                <li>{{ $clickHint }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
            <div id="killzones_container">
            </div>
        </div>

    </div>
</nav>
