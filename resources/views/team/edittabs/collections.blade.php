<?php

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteCollection;
use Illuminate\Support\Collection;

/**
 * The collections published to the team. Only their author can change them, on the collection's own page.
 *
 * @var Collection<int, DungeonRouteCollection>                                                                             $dungeonRouteCollections
 * @var array{dungeonRoutes: Collection<int, Collection<int, DungeonRoute>>, coveredDungeonCounts: Collection<int, int>} $dungeonRouteCollectionTileContents
 */
?>
@if($dungeonRouteCollections->isNotEmpty())
    <section id="team_collections" aria-labelledby="team_collections_heading">
        <h2 id="team_collections_heading" class="h4">{{ __('view_team.collections.title') }}</h2>
        <div class="row g-3 row-cols-1 row-cols-md-2 row-cols-xl-3 mb-4">
            @foreach($dungeonRouteCollections as $dungeonRouteCollection)
                <div class="col">
                    @include('common.collection.card', [
                        'dungeonRouteCollection' => $dungeonRouteCollection,
                        'dungeonRoutes' => $dungeonRouteCollectionTileContents['dungeonRoutes']->get($dungeonRouteCollection->id, collect()),
                        'coveredDungeonCount' => $dungeonRouteCollectionTileContents['coveredDungeonCounts']->get($dungeonRouteCollection->id, 0),
                        'showAuthor' => true,
                    ])
                </div>
            @endforeach
        </div>
    </section>
@endif
