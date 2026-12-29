<?php

use App\Service\Team\Dtos\TeamSummary;
use Illuminate\Support\Facades\Auth;

/**
 * Anybody with the link sees this page, so it tells nothing about the members or the routes but how many there are.
 *
 * @var TeamSummary $teamSummary
 */

$team     = $teamSummary->team;
$isMember = $teamSummary->role !== null;
?>
@extends('layouts.sitepage', [
    'breadcrumbsParams' => [$team],
    'showAds' => false,
    'title' => sprintf(__('view_team.invite.title'), $team->name),
])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => sprintf(__('view_team.invite.linkpreview_title'), $team->name),
        'description' => sprintf(__('view_team.invite.linkpreview_description'), $team->name),
        'image' => $team->iconFile?->getURL()
    ])
@endsection

@section('content')
    <div class="team_invite">
        <div class="team_invite_header">
            @include('common.team.icon', ['team' => $team, 'classes' => 'team_icon_large'])
            <div class="team_invite_text">
                <h1 class="h3">
                    {{ sprintf(__($isMember ? 'view_team.invite.already_a_member' : 'view_team.invite.invited_to_join'), $team->name) }}
                </h1>
                <p class="team_facts">
                    <span>{{ trans_choice('view_team.list.member_count', $teamSummary->memberCount) }}</span>
                    <span>{{ trans_choice('view_team.list.route_count', $teamSummary->routeCount) }}</span>
                </p>
            </div>
        </div>

        @if($isMember)
            <a href="{{ route('team.edit', ['team' => $team]) }}" class="btn btn-primary">
                {{ __('view_team.invite.return_to_team') }}
            </a>
        @else
            @auth
                <form method="POST" action="{{ route('team.invite.accept', ['invitecode' => $team->invite_code]) }}">
                    @csrf
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-user-plus" aria-hidden="true"></i> {{ __('view_team.invite.accept_invitation') }}
                    </button>
                </form>
            @else
                <p>{{ __('view_team.invite.login_or_register_to_accept') }}</p>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#login_modal">
                        {{ __('view_team.invite.login') }}
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#register_modal">
                        {{ __('view_team.invite.register') }}
                    </button>
                </div>
            @endauth

            <h2 class="h5 team_invite_after">{{ __('view_team.invite.after_joining') }}</h2>
            <ul class="team_invite_benefits">
                @foreach(['assigned_routes', 'all_routes', 'members'] as $benefit)
                    <li>
                        <i class="fas fa-check" aria-hidden="true"></i>
                        <span>{{ __(sprintf('view_team.invite.after_joining_%s', $benefit)) }}</span>
                    </li>
                @endforeach
            </ul>
            <p class="text-body-secondary">{{ __('view_team.invite.joins_as_member') }}</p>
        @endif
    </div>
@endsection
