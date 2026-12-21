<?php
/**
 * What the colours of the worth score enemy display type mean, on the boundaries of NpcWorthScore::getRating(). Stays
 * hidden while enemies are shown any other way.
 */
$ratings = ['great', 'good', 'average', 'poor', 'bad', 'none'];
?>
<ul id="enemy_worth_legend" class="enemy_worth_legend"
    aria-label="{{ __('view_common.maps.controls.enemyworthlegend.label') }}" hidden>
    @foreach($ratings as $rating)
        <li>
            <span class="enemy_worth_legend_swatch worth_{{ $rating }}"></span>{{ __(sprintf('view_common.maps.controls.enemyworthlegend.%s', $rating)) }}
        </li>
    @endforeach
</ul>
