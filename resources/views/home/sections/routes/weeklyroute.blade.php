<?php

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Repositories\Database\DungeonRoute\Dtos\WeeklyRoute;
use Illuminate\Support\Collection;

/**
 * @var Collection<int, Dungeon>                         $weeklyRouteDungeons
 * @var Collection<string, Collection<int, WeeklyRoute>> $weeklyRoutes
 * @var GameVersion                                      $userOrDefaultGameVersion
 */
?>
<div class="row g-0 my-4 px-2">
    <div class="col">
        <h2 class="h4">{{ __('view_home.sections.routes.weeklyroute.header') }}</h2>
        <p>
            {!!
                __('view_home.sections.routes.weeklyroute.subheader', [
                    'weekly_route_url' => config('keystoneguru.raider_io.weekly_route.url'),
                    'heatmaps_url' => route('dungeon.heatmap'),
                ])
            !!}
        </p>

        @include('common.dungeon.gridcards', [
            'colCount' => 12,
            'useAbbreviation' => true,
            'dungeons' => $weeklyRouteDungeons,
            'cardBodyClass' => 'p-0 py-2',
            'imageLinks' => $weeklyRoutes->mapWithKeys(function(Collection $weeklyRoutes, string $dungeonKey) use ($userOrDefaultGameVersion) {
                /** @var WeeklyRoute $weeklyRoute */
                $weeklyRoute = $weeklyRoutes->first();
                return [
                    $dungeonKey => route('dungeonroutes.discoverdungeon', [
                        'gameVersion' => $userOrDefaultGameVersion,
                        'dungeon' => $weeklyRoute->dungeonRoute->dungeon,
                    ])
                ];
            }),
            'links' => $weeklyRoutes->mapWithKeys(function(Collection $weeklyRoutes, string $dungeonKey) {
                return [
                    $dungeonKey => $weeklyRoutes->map(function(WeeklyRoute $weeklyRoute) {
                        $dungeonRoute = $weeklyRoute->dungeonRoute;
                        return [
                            'text' => __(sprintf('view_home.sections.routes.weeklyroute.%s', $weeklyRoute->type)),
                            'href' => route('dungeonroute.view', [
                                'dungeon' => $dungeonRoute->dungeon,
                                'dungeonroute' => $dungeonRoute,
                                'title' => $dungeonRoute->getTitleSlug()
                            ])
                        ];
                    })
                ];
            })
        ])
    </div>
</div>
