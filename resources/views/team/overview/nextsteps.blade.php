<?php

use App\Models\Team;

/**
 * What to do first in a team without routes. A step only comes with a button for whoever may take it.
 *
 * @var Team $team
 * @var bool $userCanAddRoute
 * @var bool $userCanManageAssignedRoutes
 */
$memberCount = $team->teamUsers->count();
?>
<div class="team_overview_content team_overview_empty">
    <h2 class="h4">{{ __('view_team.overview.no_routes') }}</h2>
    <p>{{ __('view_team.overview.next_steps.intro') }}</p>

    <ol class="team_next_steps">
        <li>
            <div class="team_next_step_text">
                <h3 class="h6">{{ __('view_team.overview.next_steps.invite') }}</h3>
                <p>{{ trans_choice('view_team.overview.next_steps.invite_description', $memberCount) }}</p>
            </div>
            <button type="button" class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#team_invite_modal">
                <i class="fas fa-user-plus" aria-hidden="true"></i> {{ __('view_team.edit.invite') }}
            </button>
        </li>
        <li>
            <div class="team_next_step_text">
                <h3 class="h6">{{ __('view_team.overview.next_steps.add_route') }}</h3>
                <p>{{ __($userCanAddRoute ? 'view_team.overview.next_steps.add_route_description' : 'view_team.overview.next_steps.add_route_description_member') }}</p>
            </div>
            @if($userCanAddRoute)
                <button type="button" class="btn btn-accent team_overview_add_routes">
                    <i class="fas fa-plus" aria-hidden="true"></i> {{ __('view_team.edittabs.routes.add_route') }}
                </button>
            @endif
        </li>
        <li>
            <div class="team_next_step_text">
                <h3 class="h6">{{ __('view_team.overview.next_steps.assign') }}</h3>
                <p>{{ __($userCanManageAssignedRoutes ? 'view_team.overview.next_steps.assign_description' : 'view_team.overview.next_steps.assign_description_member') }}</p>
            </div>
        </li>
    </ol>
</div>
