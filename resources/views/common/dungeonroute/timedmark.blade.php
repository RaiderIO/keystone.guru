<?php

use App\Repositories\Database\Dtos\PublicCharacterTimedRun;

/**
 * The highest key the route's author timed of the dungeon, linking to the character they did it with. It says something
 * about the author, not about the route. Only include it for a run DungeonRouteAuthorCharacterPageResolver gives.
 * The dungeonroute_picker_row template has the same badge; timedmark.ts shows its tooltip.
 *
 * @var PublicCharacterTimedRun $authorTimedRun
 */
?>
<a class="timed_mark badge text-bg-primary" href="{{ $authorTimedRun->raiderIOProfileUrl }}" target="_blank" rel="noopener"
   aria-label="{{ __('view_common.dungeonroute.timedmark.accessible_name', ['level' => $authorTimedRun->keyLevel]) }}"
   title="{{ __('view_common.dungeonroute.timedmark.tooltip', ['level' => $authorTimedRun->keyLevel]) }}">
    <i class="fas fa-check-circle" aria-hidden="true"></i> {{ __('view_common.dungeonroute.timedmark.label', ['level' => $authorTimedRun->keyLevel]) }}
</a>
