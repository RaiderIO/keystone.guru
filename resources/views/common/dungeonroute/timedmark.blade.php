<?php

use App\Models\DungeonRoute\DungeonRoute;

/**
 * The Verified badge: the route's author timed the dungeon at the route's key level. It links to the character they did it
 * with. Only include it for a route DungeonRouteAuthorTimedPageResolver has a character for.
 * The dungeonroute_picker_row template has the same badge; timedmark.ts shows its tooltip.
 *
 * @var DungeonRoute $dungeonroute
 * @var string       $authorCharacterUrl
 */
?>
<a class="timed_mark badge text-bg-primary" href="{{ $authorCharacterUrl }}" target="_blank" rel="noopener"
   aria-label="{{ __('view_common.dungeonroute.timedmark.accessible_name') }}"
   title="{{ __('view_common.dungeonroute.timedmark.tooltip', ['level' => $dungeonroute->level_min]) }}">
    <i class="fas fa-check-circle" aria-hidden="true"></i> {{ __('view_common.dungeonroute.timedmark.label') }}
</a>
