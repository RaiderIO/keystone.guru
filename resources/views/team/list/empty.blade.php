<?php

use App\Http\Requests\Team\TeamOpenInviteFormRequest;
use Illuminate\Support\ViewErrorBag;

/**
 * For whoever is in no team yet.
 *
 * @var ViewErrorBag $errors
 */
$inviteLinkError = $errors->getBag(TeamOpenInviteFormRequest::ERROR_BAG)->first('invite_link');
// A request with invite_link[] flashes an array
$inviteLink = is_string(old('invite_link')) ? old('invite_link') : '';
?>
<p class="team_none_intro">{{ __('view_team.list.none_intro') }}</p>

<div class="team_none">
    <section aria-labelledby="team_none_create">
        <h2 id="team_none_create" class="h4">{{ __('view_team.list.none_create') }}</h2>
        <p>{{ __('view_team.list.none_create_description') }}</p>
        <a href="{{ route('team.new') }}" class="btn btn-success" role="button">
            <i class="fas fa-plus" aria-hidden="true"></i> {{ __('view_team.list.none_create_button') }}
        </a>
    </section>

    <section aria-labelledby="team_none_join">
        <h2 id="team_none_join" class="h4">{{ __('view_team.list.none_join') }}</h2>
        <p>{{ __('view_team.list.none_join_description') }}</p>
        <form method="POST" action="{{ route('team.invite.open') }}">
            @csrf
            <label for="team_invite_link" class="form-label">{{ __('view_team.list.invite_link') }}</label>
            <div class="team_none_join_field">
                <input type="text" id="team_invite_link" name="invite_link" value="{{ $inviteLink }}"
                       class="form-control {{ $inviteLinkError === '' ? '' : 'is-invalid' }}"
                       maxlength="255" autocomplete="off" spellcheck="false" required
                       @if($inviteLinkError !== '') aria-invalid="true" aria-describedby="team_invite_link_error" @endif/>
                <button type="submit" class="btn btn-primary">{{ __('view_team.list.open_invite') }}</button>
            </div>
            @if($inviteLinkError !== '')
                <div id="team_invite_link_error" class="invalid-feedback d-block" role="alert">{{ $inviteLinkError }}</div>
            @endif
        </form>
    </section>
</div>
