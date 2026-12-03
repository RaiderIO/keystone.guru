<?php

use App\Models\Team;
use App\Models\TeamUser;

/**
 * @var Team $team
 * @var bool $userIsModerator
 * @var bool $userHasAdFreeTeamMembersPatreonBenefit
 * @var int  $userAdFreeTeamMembersRemaining
 * @var int  $userAdFreeTeamMembersMax
 */
?>

<div class="tab-pane fade" id="members" role="tabpanel" aria-labelledby="members-tab">
    <h2 class="h4">
        {{ __('view_team.edittabs.members.title') }}
    </h2>
    <div class="mb-3">
        @component('common.general.alert', ['type' => 'info', 'name' => 'team-invite-info'])
            {{ __('view_team.edittabs.members.invite_code_share_warning') }}
        @endcomponent

        <div class="row">
            <div class="col-xl-6">
                {{ html()->label(__('view_team.edittabs.members.invite_new_members'), 'team_members_invite_link') }}
                <div class="input-group">
                    {{ html()->text('team_members_invite_link', route('team.invite', ['invitecode' => $team->invite_code]))->id('team_members_invite_link')->class('form-control')->isReadonly() }}
                    <button id="team_invite_link_copy_to_clipboard" class="btn btn-info"
                            data-bs-toggle="tooltip"
                            title="{{ __('view_team.edittabs.members.copy_to_clipboard_title') }}">
                        <i class="far fa-copy"></i>
                    </button>
                    @if($userIsModerator)
                        <button id="team_invite_link_refresh" class="btn btn-info"
                                data-bs-toggle="tooltip"
                                title="{{ __('view_team.edittabs.members.refresh_invite_link_title') }}">
                            <i class="fa fa-sync"></i>
                        </button>
                    @endif
                </div>
            </div>
            @if($userIsModerator)
                <div class="col-xl-6">
                    {{ html()->label(__('view_team.edittabs.members.default_role'), 'default_role') }}
                    <?php $keys = array_keys(TeamUser::ALL_ROLES); ?>
                    {{ html()->select('default_role', array_map(function ($role) {
                        return __(sprintf('teamroles.%s', $role));
                    }, array_combine($keys, $keys)), $team->default_role)->class('form-control selectpicker') }}
                </div>
            @endif
        </div>
    </div>

    <div class="mb-3">
                <span class="">
                    @php(ob_start())
                    @include('common.thirdparty.patreon.fancylink')
                    @php($patreonLink = trim(ob_get_clean()))
                    @if( $userHasAdFreeTeamMembersPatreonBenefit )
                        {!! __('view_team.edittabs.members.ad_free_giveaway_description_available', [
                            'patreon' => $patreonLink,
                            'current' => $userAdFreeTeamMembersRemaining,
                            'max' => $userAdFreeTeamMembersMax,
                        ]) !!}
                    @else
                        {!!  __('view_team.edittabs.members.ad_free_giveaway_description_not_available', [
                            'patreon' => $patreonLink,
                            'max' => $userAdFreeTeamMembersMax,
                        ]) !!}
                    @endif
                </span>
    </div>

    <div class="mb-3">
        <table id="team_members_table" class="tablesorter default_table table-striped w-100">
            <thead>

            </thead>
        </table>
    </div>
</div>
