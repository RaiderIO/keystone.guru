<?php

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use Illuminate\Support\Collection;
use App\Models\DungeonRoute\DungeonRoute;

/**
 * @var Collection<int, DungeonRoute> $dungeonRoutes
 * @var GameVersion                   $userOrDefaultGameVersion
 * @var Collection<int, Dungeon>      $gameVersionDungeons
 */

// The headers are outside the card cache: taken from the page's dungeons, they need no query for those of the routes
$dungeonsById = $gameVersionDungeons->keyBy('id');
?>
<div class="row my-4 px-2">
    <div class="col-12">
        <h2 class="h4">{{ __('view_home.sections.routes.popular.title') }}</h2>
    </div>
    <?php
    // w-100 is required to make the cardlist show up properly - to limit the width of the container to just the screen
    ?>
    <div class="col-12">
        <div id="category_route_list" class="w-100">
            @include('common.dungeonroute.cardlist', [
                'cols' => 4,
                'affixgroup' => null,
                'dungeonroutes' => $dungeonRoutes,
                'showDungeonImage' => true,
                'useFrontPageThumbnail' => true,
                'cardHeaders' => $dungeonRoutes->mapWithKeys(function(DungeonRoute $dungeonRoute) use ($userOrDefaultGameVersion, $dungeonsById) {
                    $dungeon = $dungeonsById->get($dungeonRoute->dungeon_id) ?? $dungeonRoute->dungeon;

                    return [
                        $dungeonRoute->id => [
                            'text' => __($dungeon->name),
                            'link' => route('dungeonroutes.discoverdungeon', [
                                'gameVersion' => $userOrDefaultGameVersion,
                                'dungeon' => $dungeon,
                            ])
                        ],
                    ];
                }),
                'cache' => true,
            ])
        </div>
    </div>
</div>

@component('common.general.modal', ['id' => 'userreport_dungeonroute_modal'])
    @include('common.modal.userreport.dungeonroute')
@endcomponent
