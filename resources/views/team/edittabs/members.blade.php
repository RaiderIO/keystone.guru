<?php

use App\Models\Team;

/**
 * @var Team $team
 * @var bool $userIsModerator
 * @var bool $userHasAdFreeTeamMembersPatreonBenefit
 * @var int  $userAdFreeTeamMembersRemaining
 * @var int  $userAdFreeTeamMembersMax
 */
?>

<div class="tab-pane fade" id="members" role="tabpanel" aria-labelledby="members_tab">
    <table id="team_members_table" class="tablesorter default_table table-striped w-100">
        <thead>

        </thead>
    </table>

    <div class="d-flex flex-wrap align-items-center gap-3 mt-3">
        @if(!$userIsModerator)
            {{-- Moderators have this button in the page's header --}}
            <button type="button" class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#team_invite_modal">
                <i class="fas fa-user-plus"></i> {{ __('view_team.edit.invite') }}
            </button>
        @endif
        <div class="text-body-secondary">
            @php(ob_start())
            @include('common.thirdparty.patreon.fancylink')
            @php($patreonLink = trim(ob_get_clean()))
            @if( $userHasAdFreeTeamMembersPatreonBenefit )
                {!! __('view_team.edittabs.members.ad_free_giveaway_description_available', [
                    'patreon' => $patreonLink,
                    'current' => $userAdFreeTeamMembersRemaining,
                    'max' => $userAdFreeTeamMembersMax,
                ]) !!}
                {{ __('view_team.edittabs.members.ad_free_giveaway_pauses') }}
            @else
                {!!  __('view_team.edittabs.members.ad_free_giveaway_description_not_available', [
                    'patreon' => $patreonLink,
                    'max' => $userAdFreeTeamMembersMax,
                ]) !!}
            @endif
        </div>
    </div>
</div>
