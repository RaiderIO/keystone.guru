<?php

use App\Service\Cookies\CookieServiceInterface;
use App\Service\Team\Dtos\TeamSummary;
use Illuminate\Support\Collection;

/**
 * @var Collection<int, TeamSummary> $teamSummaries
 */

$cookieService = resolve(CookieServiceInterface::class);
$cookieService->setCookie('viewed_teams', true)
?>
@extends('layouts.sitepage', ['showAds' => false, 'title' => __('view_team.list.title')])

@section('header-title', __('view_team.list.header'))
@if($teamSummaries->isNotEmpty())
    @section('header-addition')
        <a href="{{ route('team.new') }}" class="btn btn-success" role="button">
            <i class="fas fa-plus"></i> {{ __('view_team.list.create_team') }}
        </a>
    @endsection
@endif

@section('content')
    @if($teamSummaries->isEmpty())
        @include('team.list.empty')
    @else
        <ul class="team_list">
            @foreach($teamSummaries as $teamSummary)
                <li>
                    <a href="{{ route('team.edit', ['team' => $teamSummary->team]) }}" class="team_list_row">
                        @include('common.team.icon', ['team' => $teamSummary->team])
                        <span class="team_list_text">
                            <span class="team_list_name">{{ $teamSummary->team->name }}</span>
                            <span class="team_facts">
                                @if($teamSummary->role !== null)
                                    <span>{{ __(sprintf('teamroles.%s', $teamSummary->role->value)) }}</span>
                                @endif
                                <span>{{ trans_choice('view_team.list.member_count', $teamSummary->memberCount) }}</span>
                                <span>{{ trans_choice('view_team.list.route_count', $teamSummary->routeCount) }}</span>
                            </span>
                        </span>
                        @if($teamSummary->newestRouteCreatedAt !== null)
                            <span class="team_list_newest">
                                {{ __('view_team.list.newest_route', ['time' => $teamSummary->newestRouteCreatedAt->diffForHumans()]) }}
                            </span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
