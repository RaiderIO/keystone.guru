<?php

use App\Models\DungeonRoute\DungeonRoute;
use App\Repositories\Interfaces\UserCharacterBestRunRepositoryInterface;
use App\Service\UserCharacter\UserCharacterScoreServiceInterface;
use App\Service\DungeonRoute\DungeonRouteAuthorCharacterPageResolver;
use App\Service\DungeonRoute\DungeonRouteEnemyForcesPageResolver;
use App\Service\DungeonRoute\DungeonRouteKillZoneServiceInterface;
use App\Service\View\RequestViewContextInterface;
use Illuminate\Support\Collection;

/**
 * @var Collection<int, DungeonRoute>            $dungeonroutes
 * @var int                                       $startRank
 * @var bool                                      $cache
 * @var DungeonRouteAuthorCharacterPageResolver|null  $authorCharacterResolver Like $pullForcesResolver, for the timed badge.
 * @var DungeonRouteEnemyForcesPageResolver|null  $pullForcesResolver Batches the per-pull enemy
 *      forces query across every card on the page, including any hero cards rendered alongside this
 *      leaderboard - see overview.blade.php. Built locally, scoped to just this leaderboard, when
 *      the caller doesn't already have one.
 */

$startRank ??= 1;
$cache     ??= true;
$pullForcesResolver ??= new DungeonRouteEnemyForcesPageResolver(
    app(DungeonRouteKillZoneServiceInterface::class),
    $dungeonroutes,
);
$authorCharacterResolver ??= new DungeonRouteAuthorCharacterPageResolver(
    app(UserCharacterBestRunRepositoryInterface::class),
    app(UserCharacterScoreServiceInterface::class),
    $dungeonroutes,
    app(RequestViewContextInterface::class)->isBattleNetCharactersActive(),
);
?>
@if($dungeonroutes->isEmpty())
    <div class="row g-0">
        <div class="col-xl text-center">
            <p>{{ __('view_common.dungeonroute.cardlist.no_dungeonroutes') }}</p>
            <a class="btn btn-accent" href="{{ route('dungeonroute.new') }}">
                <i class="fas fa-plus"></i> {{ __('view_common.dungeonroute.leaderboard.create_first_route') }}
            </a>
        </div>
    </div>
@else
    <div class="dungeonroute_leaderboard">
        @foreach($dungeonroutes as $dungeonroute)
            @include('common.dungeonroute.cardrow', [
                'dungeonroute' => $dungeonroute,
                'rank' => $startRank + $loop->index,
                'cache' => $cache,
                'pullForcesResolver' => $pullForcesResolver,
                'authorCharacterResolver' => $authorCharacterResolver,
            ])
        @endforeach
    </div>
@endif
