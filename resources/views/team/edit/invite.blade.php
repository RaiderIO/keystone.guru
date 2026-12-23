<?php

use App\Models\Team;

/**
 * @var Team $team
 * @var bool $userIsModerator
 */
?>
@component('common.general.modal', ['id' => 'team_invite_modal', 'labelledBy' => 'team_invite_modal_title', 'keyboard' => true])
    <h2 id="team_invite_modal_title" class="h4">{{ __('view_team.edittabs.members.invite_new_members') }}</h2>
    <p>{{ __('view_team.edittabs.members.invite_code_share_warning') }}</p>

    {{ html()->label(__('view_team.edittabs.members.invite_link'), 'team_members_invite_link') }}
    <div class="input-group">
        {{ html()->text('team_members_invite_link', route('team.invite', ['invitecode' => $team->invite_code]))->id('team_members_invite_link')->class('form-control')->isReadonly() }}
        <button type="button" id="team_invite_link_copy_to_clipboard" class="btn btn-primary">
            <i class="far fa-copy"></i> {{ __('view_team.edittabs.members.copy_invite_link') }}
        </button>
    </div>

    @if($userIsModerator)
        <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
            <button type="button" id="team_invite_link_refresh" class="btn btn-secondary">
                <i class="fas fa-sync"></i> {{ __('view_team.edittabs.members.refresh_invite_link_title') }}
            </button>
            <span class="text-body-secondary">{{ __('view_team.edittabs.members.refresh_invite_link_description') }}</span>
        </div>
    @endif
@endcomponent
