<?php

use App\Models\Team;
use Illuminate\Support\Collection;

/**
 * @var Team                  $team
 * @var Collection<int, Team> $switchableTeams
 * @var bool                  $userIsModerator
 * @var bool                  $userCanAddRoute
 */
?>
<header class="team_header">
    @isset($team->iconFile)
        <img src="{{ $team->iconFile->getURL() }}" alt="" class="team_header_icon"/>
    @endisset

    <div class="team_header_text">
        <h1 class="h3 mb-0">{{ $team->name }}</h1>
        @if(!empty($team->description))
            <p class="team_header_description text-body-secondary">{{ $team->description }}</p>
        @endif
    </div>

    @if($switchableTeams->count() > 1 || $userIsModerator || $userCanAddRoute)
        <div class="team_header_actions">
            @if($switchableTeams->count() > 1)
                <div class="team_header_switcher">
                    <label for="selected_model_id" class="visually-hidden">{{ __('view_team.edit.switch_team') }}</label>
                    <select id="selected_model_id" class="form-control selectpicker">
                        @foreach($switchableTeams as $switchableTeam)
                            @php($hasIcon = isset($switchableTeam->iconFile))
                            {{-- The explicit value matters: options without a value resolve to their (possibly empty) text, and empty-value options are treated as placeholders --}}
                            {{-- data-content is parsed as HTML by the select renderer, so its values are escaped for the markup and again for the attribute --}}
                            <option
                                value="{{ $switchableTeam->getKey() }}"
                                data-url="{{ route('team.edit', ['team' => $switchableTeam->getRouteKey()]) }}"
                                @if($hasIcon)
                                    data-content="<img src='{{ e($switchableTeam->iconFile->getURL()) }}' style='max-height: 16px;'/> {{ e($switchableTeam->name) }}"
                                @endif
                                {{ $team->getKey() === $switchableTeam->getKey() ? 'selected' : '' }}
                            >{{ $hasIcon ? '' : $switchableTeam->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            @if($userIsModerator)
                <button type="button" class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#team_invite_modal">
                    <i class="fas fa-user-plus"></i> {{ __('view_team.edit.invite') }}
                </button>
            @endif
            @if($userCanAddRoute)
                <button type="button" id="add_route_btn" class="btn btn-success">
                    <i class="fas fa-plus"></i> {{ __('view_team.edittabs.routes.add_route') }}
                </button>
            @endif
        </div>
    @endif
</header>
