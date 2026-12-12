<?php

namespace App\Http\Controllers\AdminTools;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminToolsDungeonRouteGenerateTestRoutesRequest;
use App\Http\Requests\AdminToolsGenerateTestRoutesRequest;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\User;
use App\Service\DungeonRoute\Dtos\GeneratedTestRoute;
use App\Service\DungeonRoute\TestDungeonRouteGeneratorServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use App\Service\View\RequestViewContextInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class AdminToolsGenerateTestRoutesController extends Controller
{
    private const int DELETE_BATCH_SIZE = 10;

    public function index(
        AdminToolsGenerateTestRoutesRequest       $request,
        TestDungeonRouteGeneratorServiceInterface $testDungeonRouteGeneratorService,
        SeasonServiceInterface                    $seasonService,
    ): View {
        /** @var User $user */
        $user = $request->user();

        return view('admin.tools.dungeonroute.generatetestroutes', [
            'seasons'         => Season::query()->with(['expansion', 'dungeons'])->orderByDesc('start')->get(),
            'currentSeason'   => $seasonService->getCurrentSeason(GameServerRegion::getUserOrDefaultRegion($user)),
            'dungeons'        => Dungeon::query()->active()->with('expansion')->get()->sortBy(static fn(Dungeon $dungeon) => __($dungeon->name)),
            'publishedStates' => array_keys(PublishedState::ALL),
            'maxCount'        => TestDungeonRouteGeneratorServiceInterface::MAX_ROUTES_PER_DUNGEON,
            'generatedCount'  => $testDungeonRouteGeneratorService->countGenerated($user),
        ]);
    }

    public function generateBatch(
        AdminToolsDungeonRouteGenerateTestRoutesRequest $request,
        TestDungeonRouteGeneratorServiceInterface       $testDungeonRouteGeneratorService,
    ): JsonResponse {
        $dungeon = $request->getDungeon();
        /** @var User $user */
        $user = $request->user();

        $dungeonRoutes = $testDungeonRouteGeneratorService->generate(
            $dungeon,
            $user,
            (int)$request->validated('count'),
            PublishedState::ALL[$request->validated('published_state')],
            app(RequestViewContextInterface::class)->getCurrentUserGameVersion(),
        )->map(static fn(GeneratedTestRoute $generatedTestRoute) => $generatedTestRoute->dungeonRoute);

        return response()->json([
            'processed' => $dungeonRoutes->count(),
            'dungeon'   => __($dungeon->name),
            'routes'    => $dungeonRoutes->map(static fn(DungeonRoute $dungeonRoute) => [
                'public_key'   => $dungeonRoute->public_key,
                'title'        => $dungeonRoute->title,
                'url'          => route('dungeonroute.view', ['dungeon' => $dungeon, 'dungeonroute' => $dungeonRoute, 'title' => $dungeonRoute->getTitleSlug()]),
                'enemy_forces' => $dungeonRoute->enemy_forces,
            ])->values(),
            'enemy_forces_required' => $dungeonRoutes->first()?->mappingVersion?->enemy_forces_required,
            'generated_count'       => $testDungeonRouteGeneratorService->countGenerated($user),
        ]);
    }

    public function deleteBatch(
        AdminToolsGenerateTestRoutesRequest       $request,
        TestDungeonRouteGeneratorServiceInterface $testDungeonRouteGeneratorService,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $result = $testDungeonRouteGeneratorService->deleteGenerated(self::DELETE_BATCH_SIZE, $user);

        return response()->json([
            'processed' => $result['deleted'],
            'remaining' => $result['remaining'],
        ]);
    }
}
