<?php
/**
 * The legend of the routes a RouteOverlayManager draws over the map. It floats over the bottom left of the map and
 * stays hidden while the manager draws no routes.
 *
 * @var bool          $compact      A strip of chips (swatch and title) instead of rows, without the differences switch
 * @var array<string> $dependencies The inline code that sets the map's routeOverlayManager before the legend activates
 */
$compact      ??= false;
$dependencies ??= ['common/maps/map'];
?>
@include('common.general.inline', ['path' => 'common/maps/routelegend', 'options' => [
    'dependencies' => $dependencies,
    'legendSelector' => '#route_legend',
    'rowsSelector' => '#route_legend_rows',
    'differencesSelector' => '#route_legend_differences',
    'compact' => $compact,
]])

<section id="route_legend" class="route_legend {{ $compact ? 'route_legend_compact' : '' }}"
         aria-label="{{ __('view_common.maps.controls.routelegend.label') }}" hidden>
    @if(!$compact)
        <div class="route_legend_header form-check form-switch"
             title="{{ __('view_common.maps.controls.routelegend.differences_title') }}">
            <input id="route_legend_differences" class="form-check-input" type="checkbox" role="switch" disabled>
            <label class="form-check-label" for="route_legend_differences">
                {{ __('view_common.maps.controls.routelegend.differences') }}
            </label>
        </div>
    @endif
    <ul id="route_legend_rows" class="route_legend_rows"></ul>
</section>
