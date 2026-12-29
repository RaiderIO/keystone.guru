<?php
/**
 * @var User                            $user
 * @var bool                            $creatorProfileActive
 * @var Collection<int, UserSocialLink> $socialLinks
 * @var Collection<int, DungeonRoute>   $pinnedDungeonRoutes
 * @var Collection<int, DungeonRouteCollection> $pinnedDungeonRouteCollections
 * @var Collection<int, Collection<int, DungeonRoute>> $pinnedDungeonRouteCollectionDungeonRoutes Keyed by collection id.
 * @var Collection<int, int>            $pinnedDungeonRouteCollectionCoveredDungeonCounts   Keyed by collection id.
 * @var CreatorStats|null               $creatorStats Set whenever $creatorProfileActive is.
 * @var CreatorTimedKey|null            $timedKey
 * @var PublicCharacterScore|null       $raiderIOScore
 * @var bool                            $canFollowCreator
 * @var bool                            $isFollowingCreator
 */

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteCollection;
use App\Models\User;
use App\Models\UserSocialLink;
use App\Service\UserCharacter\Dtos\PublicCharacterScore;
use App\Service\Creator\Dtos\CreatorStats;
use App\Service\Creator\Dtos\CreatorTimedKey;
use Illuminate\Support\Collection;

$creatorProfileActive ??= false;
$socialLinks          ??= collect();
$pinnedDungeonRoutes  ??= collect();
$pinnedDungeonRouteCollections ??= collect();
$pinnedDungeonRouteCollectionDungeonRoutes        ??= collect();
$pinnedDungeonRouteCollectionCoveredDungeonCounts ??= collect();
$timedKey             ??= null;
$raiderIOScore        ??= null;
$canFollowCreator     ??= false;
$isFollowingCreator   ??= false;

$title  = sprintf(__('view_profile.view.title'), $user->name);
$header = sprintf(__('view_profile.view.header'), $user->name);
?>
@extends('layouts.sitepage', [
    'title' => $title,
    'breadcrumbsParams' => [$user],
])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => $title,
        'description' => __('view_profile.view.linkpreview_description', ['name' => $user->name]),
    ])
@endsection

@include('common.general.inline', ['path' => 'profile/view', 'options' => [
    'dependencies' => ['dungeonroute/table'],
    'user' => $user,
    'followUrl' => $canFollowCreator ? route('ajax.profile.follow', ['user' => $user]) : null,
]])

{{-- The creator hero carries the page's h1 --}}
@if(!$creatorProfileActive)
    @section('header-title')
        {{ $header }}
    @endsection
@endif

@section('content')
    @if($creatorProfileActive)
        <div class="card my-4">
            <div class="card-body creator_hero row g-3 align-items-center">
                <div class="col-auto">
                    @if($user->iconFile !== null)
                        <img src="{{ $user->iconFile->getURL() }}"
                             alt="{{ $user->name }}"
                             class="creator_hero_avatar"/>
                    @else
                        <div class="creator_hero_initials" aria-hidden="true">
                            {{ $user->initials }}
                        </div>
                    @endif
                </div>

                <div class="col">
                    <h1 class="creator_hero_name h3">
                        {{ $user->name }}
                        @includeWhen($raiderIOScore !== null, 'common.user.raiderioscore', ['score' => $raiderIOScore])
                    </h1>

                    <div class="text-body-secondary small mb-2">
                        {{ implode(' · ', $creatorStats->getProfileParts()) }}
                    </div>

                    @includeWhen($timedKey !== null, 'creator.timedkey', ['timedKey' => $timedKey])

                    @if(!empty($user->bio))
                        <p class="creator_hero_bio">
                            {{ $user->bio }}
                        </p>
                    @endif
                </div>

                @if($socialLinks->isNotEmpty())
                    <div class="col-12 col-sm-auto">
                        @include('creator.socials', ['user' => $user, 'socialLinks' => $socialLinks, 'class' => 'creator_hero_socials'])
                    </div>
                @endif

                @if($canFollowCreator)
                    <div class="col-12 col-sm-auto">
                        <button type="button" id="creator_follow" class="btn btn-sm btn-primary"
                                data-following="{{ $isFollowingCreator ? '1' : '0' }}">
                            <span id="creator_not_following"
                                  style="display: {{ $isFollowingCreator ? 'none' : 'inherit' }}">
                                <i class="fas fa-user-plus"></i> {{ __('view_profile.view.follow') }}
                            </span>
                            <span id="creator_following"
                                  style="display: {{ $isFollowingCreator ? 'inherit' : 'none' }}">
                                <i class="fas fa-user-check"></i> {{ __('view_profile.view.following') }}
                            </span>
                        </button>
                    </div>
                @endif
            </div>
        </div>

        @if($pinnedDungeonRouteCollections->isNotEmpty())
            <h2 class="h4 mb-3">
                {{ __('view_profile.view.pinned_collections') }}
            </h2>

            <div class="row g-3 row-cols-1 row-cols-md-2 row-cols-xl-3 mb-4">
                @foreach($pinnedDungeonRouteCollections as $pinnedDungeonRouteCollection)
                    <div class="col">
                        @include('common.collection.card', [
                            'dungeonRouteCollection' => $pinnedDungeonRouteCollection,
                            'dungeonRoutes' => $pinnedDungeonRouteCollectionDungeonRoutes->get($pinnedDungeonRouteCollection->id, collect()),
                            'coveredDungeonCount' => $pinnedDungeonRouteCollectionCoveredDungeonCounts->get($pinnedDungeonRouteCollection->id, 0),
                        ])
                    </div>
                @endforeach
            </div>
        @endif

        @if($pinnedDungeonRoutes->isNotEmpty())
            <h2 class="h4 mb-3">
                {{ __('view_profile.view.pinned_routes') }}
            </h2>

            @include('common.dungeonroute.cardlist', [
                'cols' => 3,
                'currentAffixGroup' => null,
                'dungeonroutes' => $pinnedDungeonRoutes,
                'showDungeonImage' => true,
                'titleHeadingLevel' => 3,
            ])

            <h2 class="h4 mt-4 mb-3">
                {{ __('view_profile.view.all_routes') }}
            </h2>
        @endif
    @endif

    @include('common.dungeonroute.table', ['view' => 'userprofile'])

    @component('common.general.modal', ['id' => 'userreport_dungeonroute_modal'])
        @include('common.modal.userreport.dungeonroute')
    @endcomponent
@endsection
