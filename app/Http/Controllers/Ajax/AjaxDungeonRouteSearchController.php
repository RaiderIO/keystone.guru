<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\DungeonRoute\AjaxDungeonRouteSearchNewFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteViewFormRequest;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\File;
use App\Models\GameVersion\GameVersion;
use App\Repositories\Database\Dtos\PublicCharacterTimedRun;
use App\Repositories\Database\DungeonRoute\Dtos\KillZoneEnemyForces;
use App\Repositories\Interfaces\DungeonRoute\Dtos\DungeonRouteSearchFilter;
use App\Repositories\Interfaces\UserCharacterBestRunRepositoryInterface;
use App\Service\DungeonRoute\DungeonRouteAuthorCharacterPageResolver;
use App\Service\DungeonRoute\DungeonRouteKillZoneServiceInterface;
use App\Service\DungeonRoute\DungeonRouteSearchServiceInterface;
use App\Service\MapContext\MapContextServiceInterface;
use App\Service\UserCharacter\UserCharacterScoreServiceInterface;
use App\Service\View\RequestViewContextInterface;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;
use Teapot\StatusCode;

class AjaxDungeonRouteSearchController extends Controller
{
    public function get(
        AjaxDungeonRouteSearchNewFormRequest    $request,
        GameVersion                             $gameVersion,
        Dungeon                                 $dungeon,
        DungeonRouteSearchServiceInterface      $dungeonRouteSearchService,
        DungeonRouteKillZoneServiceInterface    $dungeonRouteKillZoneService,
        UserCharacterBestRunRepositoryInterface $userCharacterBestRunRepository,
        UserCharacterScoreServiceInterface      $userCharacterScoreService,
        RequestViewContextInterface             $requestViewContext,
    ): Response {
        try {
            $result = $dungeonRouteSearchService->search(
                DungeonRouteSearchFilter::fromArray(
                    $request->getMappingVersion(),
                    $request->validated(),
                ),
            );

            if ($result->isEmpty()) {
                return response()->noContent(); // 204, empty body
            }

            $forcesByRouteId = $dungeonRouteKillZoneService->getEnemyForcesPerKillZoneForRoutes($result);

            $authorCharacterResolver = new DungeonRouteAuthorCharacterPageResolver(
                $userCharacterBestRunRepository,
                $userCharacterScoreService,
                $result,
                $requestViewContext->isBattleNetCharactersActive(),
            );

            return response()->json(
                $result->map(static fn(DungeonRoute $dungeonRoute): array => self::toSearchResult(
                    $dungeonRoute,
                    $forcesByRouteId->get($dungeonRoute->id, collect()),
                    $authorCharacterResolver->getAuthorTimedRun($dungeonRoute),
                ))->values(),
            );
        } catch (Exception $exception) {
            report($exception);

            return response()->json(
                ['message' => __('controller.generic.error.unexpected')],
                StatusCode::INTERNAL_SERVER_ERROR,
            );
        }
    }

    public function getMapContext(
        DungeonRouteViewFormRequest $request,
        DungeonRoute                $dungeonRoute,
        MapContextServiceInterface  $mapContextService,
        RequestViewContextInterface $requestViewContext,
    ): JsonResponse {
        try {
            return response()->json(
                $mapContextService->createMapContextDungeonRoute($dungeonRoute, app(RequestViewContextInterface::class)->getMapFacadeStyle(), $requestViewContext->shouldFollowKillZonePathWalkGraph(), $requestViewContext->shouldKillZonePathAvoidAggro())->toArray(),
            );
        } catch (Exception $exception) {
            report($exception);

            return response()->json(
                ['message' => __('controller.generic.error.unexpected')],
                StatusCode::INTERNAL_SERVER_ERROR,
            );
        }
    }

    /**
     * A route in the shape of an /ajax/routes row, as far as the route picker's row reads it.
     *
     * @param  Collection<int, KillZoneEnemyForces> $pullForces
     * @return array<string, mixed>
     */
    private static function toSearchResult(DungeonRoute $dungeonRoute, Collection $pullForces, ?PublicCharacterTimedRun $authorTimedRun): array
    {
        return [
            'public_key'                    => $dungeonRoute->public_key,
            'mapping_version_id'            => $dungeonRoute->mapping_version_id,
            'title'                         => $dungeonRoute->title,
            'published'                     => $dungeonRoute->published,
            'level_min'                     => $dungeonRoute->level_min,
            'level_max'                     => $dungeonRoute->level_max,
            'author_timed_run'              => $authorTimedRun?->toArray(),
            'teeming'                       => $dungeonRoute->teeming,
            'views'                         => $dungeonRoute->views,
            'rating'                        => $dungeonRoute->rating,
            'rating_count'                  => $dungeonRoute->rating_count,
            'enemy_forces'                  => $dungeonRoute->enemy_forces,
            'enemy_forces_required'         => $dungeonRoute->getMappingVersionOrFail()->enemy_forces_required,
            'enemy_forces_required_teeming' => $dungeonRoute->getMappingVersionOrFail()->enemy_forces_required_teeming,
            'has_thumbnail'                 => $dungeonRoute->has_thumbnail,
            'thumbnails'                    => $dungeonRoute->thumbnails
                ->map(static fn(File $file): array => ['url' => $file->getURL()])
                ->values()
                ->all(),
            'url' => route('dungeonroute.view', [
                'dungeon'      => $dungeonRoute->dungeon,
                'dungeonroute' => $dungeonRoute,
                'title'        => $dungeonRoute->getTitleSlug(),
            ]),
            'dungeon' => [
                'id'        => $dungeonRoute->dungeon->id,
                'name'      => $dungeonRoute->dungeon->name,
                'key'       => $dungeonRoute->dungeon->key,
                'expansion' => ['key' => $dungeonRoute->dungeon->expansion->key],
            ],
            'pull_forces' => $pullForces
                ->map(static fn(KillZoneEnemyForces $pull): array => [
                    'enemy_forces' => $pull->enemyForces,
                    'has_boss'     => $pull->hasBoss,
                ])
                ->values()
                ->all(),
        ];
    }
}
