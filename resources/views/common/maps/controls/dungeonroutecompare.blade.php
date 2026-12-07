<?php
/**
 * Draws the routes of a MapContextDungeonRouteCompare over the map, with their legend.
 *
 * @var list<string> $hiddenRouteKeys The routes that start switched off
 * @var bool         $updateUrl       Whether switching a route on or off is written to the page's URL
 * @var bool         $compact         Whether the legend is a strip of chips rather than rows
 * @var bool         $showLegend      Whether the routes get a legend at all
 * @var bool         $differences     Whether the differences between the routes are shown from the start
 */
$updateUrl   ??= true;
$compact     ??= false;
$showLegend  ??= true;
$differences ??= false;
?>
@include('common.general.inline', ['path' => 'common/maps/dungeonroutecompare', 'options' => [
    'dependencies' => ['common/maps/map'],
    'maxRoutes' => (int)config('keystoneguru.dungeon_route_compare.max_routes'),
    'hiddenPublicKeys' => $hiddenRouteKeys,
    'hiddenQueryParameter' => $updateUrl ? 'hidden' : null,
    'differences' => $differences,
]])

@if($showLegend)
    @include('common.maps.controls.routelegend', [
        'compact' => $compact,
        'dependencies' => ['common/maps/dungeonroutecompare'],
    ])
@endif
