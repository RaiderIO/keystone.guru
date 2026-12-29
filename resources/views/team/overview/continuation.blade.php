<?php

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Season;
use App\Service\Team\Dtos\TeamAssignedRouteContinuation;

/**
 * Brings an assigned route from an earlier season into the current one. The script handles the button.
 *
 * @var string                      $id
 * @var int                         $assignedRouteId
 * @var DungeonRoute                $dungeonRoute
 * @var TeamAssignedRouteContinuation $continuation
 * @var Season                      $season
 */
$label = match (true) {
    $continuation->copy === null       => 'continue',
    $continuation->isCopyOpenToTeam()  => 'continue_with_copy',
    default                            => 'continue_with_own_copy',
};
$translations = ['season' => __($season->name_long), 'author' => $continuation->copy->author->name ?? ''];
?>
<div class="team_overview_continuation">
@if($continuation->isWaitingForAuthor)
    <p class="team_overview_continuation_hint">
        {{ __('view_team.overview.continue_waiting_for_author', $translations) }}
    </p>
@else
    <button type="button" id="{{ $id }}" class="btn btn-sm btn-accent team_overview_continue"
            data-assigned-route-id="{{ $assignedRouteId }}" aria-describedby="{{ $id }}_hint">
        {{ __(sprintf('view_team.overview.%s', $label), $translations) }}
        <span class="visually-hidden">{{ $dungeonRoute->title }}</span>
    </button>
    <p id="{{ $id }}_hint" class="team_overview_continuation_hint">
        {{ __(sprintf('view_team.overview.%s_hint', $label), $translations) }}
    </p>
@endif
</div>
