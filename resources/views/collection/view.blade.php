<?php

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteCollection;
use App\Repositories\Interfaces\UserCharacterBestRunRepositoryInterface;
use App\Service\UserCharacter\UserCharacterScoreServiceInterface;
use App\Service\DungeonRoute\Dtos\DungeonRouteCollectionGroup;
use App\Service\DungeonRoute\DungeonRouteAuthorCharacterPageResolver;
use App\Service\DungeonRoute\DungeonRouteEnemyForcesPageResolver;
use App\Service\DungeonRoute\DungeonRouteKillZoneServiceInterface;
use App\Service\View\RequestViewContextInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * @var DungeonRouteCollection                       $dungeonRouteCollection
 * @var Collection<int, DungeonRoute>                $dungeonRoutes
 * @var Collection<int, DungeonRouteCollectionGroup> $dungeonRouteGroups
 * @var int                                          $coveredDungeonCount
 */

$author = $dungeonRouteCollection->user;
$title  = __('view_collection.view.title_by_author', [
    'name'   => $dungeonRouteCollection->name,
    'author' => $author->name,
]);

$groupAnchor = static fn(DungeonRouteCollectionGroup $dungeonRouteGroup): string => sprintf(
    'collection_dungeon_%d',
    $dungeonRouteGroup->dungeon->id ?? 0,
);

$isEmpty = $dungeonRoutes->isEmpty();

$pullForcesResolver = new DungeonRouteEnemyForcesPageResolver(
    app(DungeonRouteKillZoneServiceInterface::class),
    $dungeonRoutes,
);

$authorCharacterResolver = new DungeonRouteAuthorCharacterPageResolver(
    app(UserCharacterBestRunRepositoryInterface::class),
    app(UserCharacterScoreServiceInterface::class),
    $dungeonRoutes,
    app(RequestViewContextInterface::class)->isBattleNetCharactersActive(),
);

$coveredDungeonRouteGroups = $dungeonRouteGroups
    ->filter(static fn(DungeonRouteCollectionGroup $dungeonRouteGroup): bool => $dungeonRouteGroup->dungeonRoutes->isNotEmpty());

$uncoveredDungeonNames = $dungeonRouteGroups
    ->filter(static fn(DungeonRouteCollectionGroup $dungeonRouteGroup): bool => $dungeonRouteGroup->dungeonRoutes->isEmpty() && $dungeonRouteGroup->dungeon !== null)
    ->map(static fn(DungeonRouteCollectionGroup $dungeonRouteGroup): string => __($dungeonRouteGroup->dungeon->name ?? ''));
?>
@extends('layouts.sitepage', [
    'title' => $title,
    'breadcrumbsParams' => [$dungeonRouteCollection],
])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => $title,
        'description' => Str::limit(sprintf(
            '%s %s',
            trans_choice('view_collection.view.linkpreview_description', $dungeonRoutes->count(), ['author' => $author->name, 'count' => $dungeonRoutes->count()]),
            Str::squish((string)$dungeonRouteCollection->description) ?: __('view_collection.view.linkpreview_details'),
        ), 300, '...', true),
    ])
@endsection

@include('common.general.inline', ['path' => 'collection/view', 'options' => [
    'copyLinkButtonSelector' => '#collection_copy_link',
]])

@section('content')
    <header class="card collection_header my-4">
        <div class="card-body collection_header_body">
            <div class="collection_header_text">
                <h1 class="collection_header_name h3">
                    {{ $dungeonRouteCollection->name }}
                </h1>

                <div class="collection_header_meta text-body-secondary small">
                    <a href="{{ route('profile.view', ['user' => $author]) }}" class="collection_header_author">
                        @if($author->iconFile !== null)
                            <img src="{{ $author->iconFile->getURL() }}" alt="" class="collection_header_avatar"/>
                        @else
                            <span class="collection_header_avatar collection_header_initials" aria-hidden="true">
                                {{ $author->initials }}
                            </span>
                        @endif
                        {{ __('view_collection.view.by_author', ['author' => $author->name]) }}
                    </a>
                    <span aria-hidden="true">&middot;</span>
                    <span>
                        @include('common.collection.kind', [
                            'dungeonRouteCollection' => $dungeonRouteCollection,
                            'coveredDungeonCount' => $coveredDungeonCount,
                        ])
                    </span>
                    <span aria-hidden="true">&middot;</span>
                    <span>
                        {{ trans_choice('view_collection.view.route_count', $dungeonRoutes->count(), ['count' => $dungeonRoutes->count()]) }}
                    </span>
                    @if($dungeonRouteCollection->dungeonRouteCollectionCategory !== null)
                        <span class="badge text-bg-primary">
                            {{ $dungeonRouteCollection->dungeonRouteCollectionCategory->getTranslatedName() }}
                        </span>
                    @endif
                </div>

                @if(!empty($dungeonRouteCollection->description))
                    <p class="collection_header_description">
                        {{ $dungeonRouteCollection->description }}
                    </p>
                @endif
            </div>

            <div class="collection_header_actions">
                <button type="button" id="collection_copy_link" class="btn btn-primary"
                        data-url="{{ route('collection.view', ['dungeonRouteCollection' => $dungeonRouteCollection]) }}">
                    <i class="fas fa-link" aria-hidden="true"></i> {{ __('view_collection.view.copy_link') }}
                </button>
                @can('edit', $dungeonRouteCollection)
                    <a href="{{ route('collection.edit', ['dungeonRouteCollection' => $dungeonRouteCollection]) }}"
                       class="btn btn-primary">
                        <i class="fas fa-pencil-alt" aria-hidden="true"></i> {{ __('view_collection.view.edit') }}
                    </a>
                @endcan
            </div>
        </div>
    </header>

    @if($isEmpty)
        <div class="card">
            <div class="card-body text-center">
                @if($dungeonRouteCollection->mayUserEdit(Auth::user()))
                    <p>{{ __('view_collection.view.no_routes_owner') }}</p>
                    <a href="{{ route('collection.edit', $dungeonRouteCollection) }}" class="btn btn-primary">
                        <i class="fas fa-plus"></i> {{ __('view_collection.view.add_routes') }}
                    </a>
                @else
                    {{ __('view_collection.view.no_routes') }}
                @endif
            </div>
        </div>
    @else
        <div class="row row-cols-1 row-cols-lg-2 g-3">
            @foreach($coveredDungeonRouteGroups as $dungeonRouteGroup)
                <?php
                $dungeonName       = __($dungeonRouteGroup->dungeon->name ?? '');
                $dungeonRouteCount = $dungeonRouteGroup->dungeonRoutes->count();
                $headingId         = sprintf('%s_heading', $groupAnchor($dungeonRouteGroup));
                ?>
                <div class="col">
                    <section id="{{ $groupAnchor($dungeonRouteGroup) }}" class="collection_slot collection_dungeon h-100"
                             style="background-image: url('{{ $dungeonRouteGroup->dungeon->getImageUrl() }}')"
                             aria-labelledby="{{ $headingId }}">
                        <div class="collection_slot_scrim h-100 p-2">
                            <div class="collection_dungeon_header">
                                <h2 id="{{ $headingId }}" class="h6 fw-bold mb-0">{{ $dungeonName }}</h2>
                                <span class="collection_dungeon_count small">
                                    {{ trans_choice('view_collection.view.route_count', $dungeonRouteCount, ['count' => $dungeonRouteCount]) }}
                                </span>
                            </div>

                            <div class="dungeonroute_leaderboard dungeonroute_leaderboard_narrow">
                                @foreach($dungeonRouteGroup->dungeonRoutes as $dungeonRoute)
                                    @include('common.dungeonroute.cardrow', [
                                        'dungeonroute' => $dungeonRoute,
                                        'rank' => $dungeonRouteCount > 1 ? $loop->iteration : null,
                                        'cache' => true,
                                        'pullForcesResolver' => $pullForcesResolver,
                                        'authorCharacterResolver' => $authorCharacterResolver,
                                    ])
                                @endforeach
                            </div>
                        </div>
                    </section>
                </div>
            @endforeach
        </div>

        @if($uncoveredDungeonNames->isNotEmpty())
            <p class="collection_not_covered text-body-secondary small mt-3 mb-0">
                {{ __('view_collection.view.not_covered', ['dungeons' => $uncoveredDungeonNames->implode(', ')]) }}
            </p>
        @endif
    @endif

    @component('common.general.modal', ['id' => 'userreport_dungeonroute_modal'])
        @include('common.modal.userreport.dungeonroute')
    @endcomponent
@endsection
