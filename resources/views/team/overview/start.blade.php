<?php

use App\Models\Team;

/**
 * What assigned routes are, for a team that has routes but never assigned one.
 *
 * @var Team $team
 * @var bool $userCanManageAssignedRoutes
 */
$moderators = $userCanManageAssignedRoutes ? collect() : $team->getModerators();
?>
<div class="team_overview_start">
    @if($userCanManageAssignedRoutes)
        <h2 class="h4">{{ __('view_team.overview.start.title') }}</h2>
        <p>{{ __('view_team.overview.start.description') }}</p>
        <p class="team_overview_start_note">{{ __('view_team.overview.start.settings') }}</p>
    @else
        <h2 class="h4">{{ __('view_team.overview.start.title_member') }}</h2>
        <p>{{ __('view_team.overview.start.description_member') }}</p>
        @if($moderators->isNotEmpty() && $moderators->count() <= 5)
            <p class="team_overview_start_note">
                {{ __('view_team.overview.start.moderators', ['names' => $moderators->implode('name', ', ')]) }}
            </p>
        @endif
    @endif
</div>
