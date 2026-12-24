<?php

use App\Models\Mapping\MapFacadeStyle;
use App\Models\Polyline;
use App\Models\User;
use App\Service\View\RequestViewContextInterface;
use Illuminate\Support\Facades\Auth;

$requestViewContext = app(RequestViewContextInterface::class);

$mapFacadeStyleChecked            = app(RequestViewContextInterface::class)->getMapFacadeStyle() === MapFacadeStyle::Facade;
$killzonePathWeight               = Auth::user()?->kill_zone_path_weight ?? (int)($_COOKIE['kill_zone_path_weight'] ?? User::DEFAULT_KILL_ZONE_PATH_WEIGHT); // @phpstan-ignore nullsafe.neverNull
$showKillZonePathWalked           = ($dungeonroute ?? null) !== null && $requestViewContext->isKillZonePathWalkGraphAvailable();
$killZonePathWalked               = $requestViewContext->isKillZonePathWalked();
$mapZoomSpeed                     = $_COOKIE['map_zoom_speed'] ?? '50';
$mapNumberStyleChecked            = ($_COOKIE['map_number_style'] ?? 'enemy_forces') === 'percentage';
$mapHeatmapShowTooltips           = $_COOKIE['map_heatmap_show_tooltips'] ?? 1;
$mapHeatmapShowOnTop              = (bool)($_COOKIE['map_heatmap_show_on_top'] ?? false);
$mapUnkilledEnemyOpacity          = $_COOKIE['map_unkilled_enemy_opacity'] ?? '50';
$mapUnkilledImportantEnemyOpacity = $_COOKIE['map_unkilled_important_enemy_opacity'] ?? '80';
$mapEnemyAggressivenessBorder     = $_COOKIE['map_enemy_aggressiveness_border'] ?? 0;
$mapEnemyDangerousBorder          = $_COOKIE['map_enemy_dangerous_border'] ?? 0;
$polylineWeights                  = array_combine(range(Polyline::WEIGHT_MIN, Polyline::WEIGHT_MAX), range(Polyline::WEIGHT_MIN, Polyline::WEIGHT_MAX));
?>
<div class="draw_settings_tools container">

    <h4>{{ __('view_common.forms.mapsettings.general') }}</h4>

    <!-- Map zoom speed -->
    <div class="mb-3">
        <div class="row">
            <div class="col">
                <label for="map_settings_zoom_speed">
                    {{ __('view_common.forms.mapsettings.zoom_speed') }}
                    <i class="fas fa-info-circle" data-bs-toggle="tooltip"
                       title="{{ __('view_common.forms.mapsettings.zoom_speed_title') }}">

                    </i>
                </label>
            </div>
        </div>
        <div class="row">
            <div class="col">
                <input id="map_settings_zoom_speed" class="map_settings_range" type="range" min="0"
                       max="100" value="{{ $mapZoomSpeed }}">
            </div>
            <div class="col-auto value">
                {{ $mapZoomSpeed }}
            </div>
        </div>
    </div>

    <h4>{{ __('view_common.forms.mapsettings.heatmap') }}</h4>

    <!-- Heatmap tooltips -->
    <div class="mb-3">
        <div class="row g-0">
            <div class="col pe-2">
                <div class="form-check">
                    {{ html()->checkbox('map_settings_heatmap_show_tooltips', $mapHeatmapShowTooltips, 1)->id('map_settings_heatmap_show_tooltips')->class('form-check-input') }}
                    <label for="map_settings_heatmap_show_tooltips" class="form-check-label">
                        {{ __('view_common.forms.mapsettings.show_heatmap_tooltips') }}
                        <i class="fas fa-info-circle"
                           data-bs-toggle="tooltip"
                           title="{{ __('view_common.forms.mapsettings.show_heatmap_tooltips_title') }}"></i>
                    </label>
                </div>
            </div>
        </div>
    </div>

    <!-- Heatmap render order -->
    <div class="mb-3">
        <div class="row">
            <div class="col">
                <label for="map_settings_heatmap_show_on_top">
                    {{ __('view_common.forms.mapsettings.heatmap_render_order') }}
                    <i class="fas fa-info-circle"
                       data-bs-toggle="tooltip"
                       title="{{ __('view_common.forms.mapsettings.heatmap_render_order_title') }}"></i>
                </label>
            </div>
        </div>
        <div class="row">
            <div class="col">
                <input id="map_settings_heatmap_show_on_top" type="checkbox"
                       {{ $mapHeatmapShowOnTop ? 'checked' : '' }}
                       data-toggle="toggle" data-width="150px" data-height="20px"
                       data-onstyle="primary" data-offstyle="primary"
                       data-on="{{ __('view_common.forms.mapsettings.heatmap_render_order_on_top') }}"
                       data-off="{{ __('view_common.forms.mapsettings.heatmap_render_order_behind') }}">
            </div>
        </div>
    </div>

    <h4>{{ __('view_common.forms.mapsettings.enemies') }}</h4>

    <!-- Enemy number style -->
    <div class="mb-3">
        <div class="row">
            <div class="col">
                <label for="killzones_pulls_settings_map_number_style">
                    {{ __('view_common.forms.mapsettings.enemy_number_style') }}
                    <i class="fas fa-info-circle" data-bs-toggle="tooltip"
                       title="{{ __('view_common.forms.mapsettings.enemy_number_style_title') }}"></i>
                </label>
            </div>
        </div>
        <div class="row">
            <div class="col">
                <input id="killzones_pulls_settings_map_number_style" type="checkbox"
                       {{ $mapNumberStyleChecked ? 'checked' : '' }}
                       data-toggle="toggle" data-width="200px" data-height="20px"
                       data-onstyle="primary" data-offstyle="primary"
                       data-on="{{ __('view_common.forms.mapsettings.percentage') }}"
                       data-off="{{ __('view_common.forms.mapsettings.enemy_forces') }}">
            </div>
        </div>
    </div>

    <!-- Unkilled enemy opacity -->
    <div class="mb-3">
        <div class="row">
            <div class="col">
                <label for="map_settings_unkilled_enemy_opacity">
                    {{ __('view_common.forms.mapsettings.unkilled_enemy_opacity') }}
                    <i class="fas fa-info-circle" data-bs-toggle="tooltip"
                       title="{{ __('view_common.forms.mapsettings.unkilled_enemy_opacity_title') }}">

                    </i>
                </label>
            </div>
        </div>
        <div class="row">
            <div class="col">
                <input id="map_settings_unkilled_enemy_opacity" class="map_settings_range" type="range" min="0"
                       max="100" value="{{ $mapUnkilledEnemyOpacity }}">
            </div>
            <div class="col-auto value">
                {{ $mapUnkilledEnemyOpacity }}
            </div>
        </div>
    </div>

    <!-- Unkilled important enemy opacity -->
    <div class="mb-3">
        <div class="row">
            <div class="col">
                <label for="map_settings_unkilled_important_enemy_opacity">
                    {{ __('view_common.forms.mapsettings.unkilled_important_enemy_opacity') }} <i
                        class="fas fa-info-circle" data-bs-toggle="tooltip"
                        title="{{ __('view_common.forms.mapsettings.unkilled_important_enemy_opacity_title') }}"></i>
                </label>
            </div>
        </div>
        <div class="row">
            <div class="col">
                <input id="map_settings_unkilled_important_enemy_opacity" class="map_settings_range" type="range"
                       min="0" max="100" value="{{ $mapUnkilledImportantEnemyOpacity }}">
            </div>
            <div class="col-auto value">
                {{ $mapUnkilledImportantEnemyOpacity }}
            </div>
        </div>
    </div>

    <!-- Aggressiveness border -->
    <div class="mb-3">
        <div class="row g-0">
            <div class="col pe-2">
                <div class="form-check">
                    {{ html()->checkbox('map_settings_enemy_aggressiveness_border', $mapEnemyAggressivenessBorder, 1)->id('map_settings_enemy_aggressiveness_border')->class('form-check-input') }}
                    <label for="map_settings_enemy_aggressiveness_border" class="form-check-label">
                        {{ __('view_common.forms.mapsettings.show_aggressiveness_border') }}
                        <i class="fas fa-info-circle"
                           data-bs-toggle="tooltip"
                           title="{{ __('view_common.forms.mapsettings.show_aggressiveness_border_title') }}"></i>
                    </label>
                </div>
            </div>
        </div>
    </div>

    <!-- Dangerous enemies -->
    <div class="mb-3">
        <div class="row g-0">
            <div class="col pe-2">
                <div class="form-check">
                    {{ html()->checkbox('map_settings_enemy_dangerous_border', $mapEnemyDangerousBorder, 1)->id('map_settings_enemy_dangerous_border')->class('form-check-input') }}
                    <label for="map_settings_enemy_dangerous_border" class="form-check-label">
                        {{ __('view_common.forms.mapsettings.highlight_dangerous_enemies') }}
                        <i class="fas fa-info-circle"
                           data-bs-toggle="tooltip"
                           title="{{ __('view_common.forms.mapsettings.highlight_dangerous_enemies_title') }}">

                        </i>
                    </label>
                </div>
            </div>
        </div>
    </div>

    <h4>{{ __('view_common.forms.mapsettings.kill_zone_path') }}</h4>

    <!-- Killzone path stroke width -->
    <div class="mb-3">
        <div class="row">
            <div class="col">
                <label for="map_settings_kill_zone_path_weight">
                    {{ __('view_common.forms.mapsettings.kill_zone_path_weight') }}
                    <i class="fas fa-info-circle" data-bs-toggle="tooltip"
                       title="{{ __('view_common.forms.mapsettings.kill_zone_path_weight_title') }}"></i>
                </label>
            </div>
        </div>
        <div class="row">
            <div class="col">
                <input id="map_settings_kill_zone_path_weight" class="map_settings_range" type="range" min="1"
                       max="5" value="{{ $killzonePathWeight }}">
            </div>
            <div class="col-auto value">
                {{ $killzonePathWeight }}
            </div>
        </div>
    </div>

    @if($showKillZonePathWalked)
        <!-- Killzone path walked or straight -->
        <div class="mb-3">
            <div class="row g-0">
                <div class="col pe-2">
                    <div class="form-check">
                        {{ html()->checkbox('map_settings_kill_zone_path_walked', $killZonePathWalked, 1)->id('map_settings_kill_zone_path_walked')->class('form-check-input') }}
                        <label for="map_settings_kill_zone_path_walked" class="form-check-label">
                            {{ __('view_common.forms.mapsettings.kill_zone_path_walked') }}
                            <i class="fas fa-info-circle"
                               data-bs-toggle="tooltip"
                               title="{{ __('view_common.forms.mapsettings.kill_zone_path_walked_title') }}"></i>
                        </label>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if($edit)
        <h4 class="mt-4">{{ __('view_common.forms.mapsettings.drawing') }}</h4>
        <!-- Default line weight -->
        <div class="mb-3">
            <div class="row">
                <div class="col">
                    <label for="edit_route_freedraw_options_weight">
                        {{ __('view_common.forms.mapsettings.default_line_weight') }}
                        <i class="fas fa-info-circle"
                           data-bs-toggle="tooltip"
                           title="{{ __('view_common.forms.mapsettings.default_line_weight_title') }}">
                        </i>
                    </label>
                </div>
            </div>
            <div class="row">
                <div class="col line_weight_selection">
                        <?php // Select floor thing is a place holder because otherwise the selectpicker will complain on an empty select ?>
                    {{ html()->select('edit_route_freedraw_options_weight', $polylineWeights, $_COOKIE['polyline_default_weight'] ?? 3)->id('edit_route_freedraw_options_weight')->class('form-control selectpicker') }}
                </div>
            </div>
            <div class="row">
                <div class="col">
                    <label for="edit_route_freedraw_options_weight">
                        {{ __('view_common.forms.mapsettings.default_line_color') }}
                        <i class="fas fa-info-circle"
                           data-bs-toggle="tooltip"
                           title="{{ __('view_common.forms.mapsettings.default_line_color_title') }}">
                        </i>
                    </label>
                </div>
            </div>
            <div class="row">
                <div class="col default_color_selection">
                    <div id="edit_route_freedraw_options_color" class="w-100">

                    </div>
                </div>
            </div>
        </div>
        <!-- Default polygon fill opacity -->
        <div class="mb-3">
            <label for="edit_route_polygon_options_fill_opacity">
                {{ __('view_common.forms.mapsettings.default_polygon_fill_opacity') }}
                <i class="fas fa-info-circle"
                   data-bs-toggle="tooltip"
                   title="{{ __('view_common.forms.mapsettings.default_polygon_fill_opacity_title') }}">
                </i>
            </label>
            {{ html()->select(
                'edit_route_polygon_options_fill_opacity',
                collect(range(0, 100, 10))->mapWithKeys(static fn(int $percentage) => [$percentage => sprintf('%d%%', $percentage)]),
                20
            )->id('edit_route_polygon_options_fill_opacity')->class('form-control selectpicker') }}
        </div>
    @endif
</div>
