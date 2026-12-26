<?php

use App\Logic\Structs\KeyLevelRange;
use App\Service\DungeonRoute\DungeonRouteEnemyForcesPageResolver;
use App\Service\Team\Dtos\TeamAgreedRouteCoverage;
use App\Service\Team\Dtos\TeamOverview;
use Illuminate\Support\HtmlString;

/**
 * Every route of the team for the chosen dungeon.
 *
 * @var TeamOverview                        $teamOverview
 * @var DungeonRouteEnemyForcesPageResolver $pullForcesResolver
 * @var bool                                $userCanManageAgreedRoutes
 * @var string                              $idPrefix     The page shows this list on two tabs
 * @var KeyLevelRange|null                  $wantedLevels The levels a route is wanted for
 */
$wantedLevels ??= null;
$coverageByRouteId = $teamOverview->getDungeonCoverage()
    ->groupBy(static fn(TeamAgreedRouteCoverage $coverage): int => $coverage->agreedRoute->dungeon_route_id);
?>
@foreach($teamOverview->dungeonRoutes as $dungeonRoute)
    <?php $routeCoverage = $coverageByRouteId->get($dungeonRoute->id, collect()); ?>
    @include('common.dungeonroute.cardrow', [
        'dungeonroute' => $dungeonRoute,
        'cache' => false,
        'pullForcesResolver' => $pullForcesResolver,
        'footer' => $routeCoverage->isEmpty() && !$userCanManageAgreedRoutes ? null : new HtmlString(view('team.overview.rowfooter', [
            'teamOverview' => $teamOverview,
            'dungeonRoute' => $dungeonRoute,
            'routeCoverage' => $routeCoverage,
            'userCanManageAgreedRoutes' => $userCanManageAgreedRoutes,
            'idPrefix' => $idPrefix,
            'proposedLevels' => $teamOverview->getProposedLevels($dungeonRoute, $wantedLevels),
        ])->render()),
    ])
@endforeach
