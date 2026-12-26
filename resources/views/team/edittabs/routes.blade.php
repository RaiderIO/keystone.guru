<?php

use App\Http\Requests\Team\TeamAddRoutesFormRequest;
use App\Models\GameVersion\GameVersion;
use App\Models\Team;

/**
 * @var Team        $team
 * @var bool        $userCanAddRoute
 * @var string      $inlineId
 * @var string      $routePickerId
 * @var GameVersion $currentUserGameVersion
 */
?>
<div class="tab-pane fade" id="routes" role="tabpanel" aria-labelledby="routes_tab">
    @include('common.dungeonroute.table', ['inlineId' => $inlineId, 'view' => 'team', 'team' => $team])
</div>

@if($userCanAddRoute)
    @include('common.dungeonroute.picker', [
        'id' => $routePickerId,
        'title' => sprintf(__('view_team.edittabs.routes.picker_title'), $team->name),
        'sourceScope' => 'mine_without_team',
        'sourceTeam' => $team,
        'lockedGameVersion' => $currentUserGameVersion,
        'max' => TeamAddRoutesFormRequest::MAX_ROUTES_PER_REQUEST,
        'actionUrl' => sprintf('/ajax/team/%s/route', $team->public_key),
        'openButtonSelector' => '#add_route_btn',
    ])
@endif
