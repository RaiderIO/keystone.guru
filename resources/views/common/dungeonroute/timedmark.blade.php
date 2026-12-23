<?php

use App\Models\DungeonRoute\DungeonRoute;

/**
 * Says that the route's author timed the dungeon at the route's key level. Only include it for a route
 * DungeonRouteAuthorTimedPageResolver says yes to. Never name the character: it is the author's private data.
 * The dungeonroute_picker_row template has the same mark; timedmark.ts shows its tooltip.
 *
 * @var DungeonRoute $dungeonroute
 */
?>
<span class="timed_mark" tabindex="0" role="img"
      aria-label="{{ __('view_common.dungeonroute.timedmark.accessible_name') }}"
      title="{{ __('view_common.dungeonroute.timedmark.tooltip', ['level' => $dungeonroute->level_min]) }}">
    <i class="fas fa-check" aria-hidden="true"></i> {{ __('view_common.dungeonroute.timedmark.label') }}
</span>
