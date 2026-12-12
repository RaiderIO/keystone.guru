<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreatorDirectoryFormRequest;
use App\Models\DungeonRoute\DungeonRouteCollectionCategory;
use App\Models\GameServerRegion;
use App\Service\Creator\CreatorDirectoryServiceInterface;
use App\Service\View\RequestViewContextInterface;
use Illuminate\View\View;

class CreatorDirectoryController extends Controller
{
    /**
     * The creator directory: everyone with enough published routes who has not opted out, with an
     * optional name search, optional filters on the kind of collections they share and on a dungeon
     * they make routes for, and a sort.
     */
    public function index(
        CreatorDirectoryFormRequest      $request,
        CreatorDirectoryServiceInterface $creatorDirectoryService,
    ): View {
        $search   = $request->search();
        $category = $request->dungeonRouteCollectionCategory();
        $dungeon  = $request->dungeon();
        $sort     = $request->sort();

        $gameVersion         = app(RequestViewContextInterface::class)->getCurrentUserGameVersion();
        $userOrDefaultRegion = GameServerRegion::getUserOrDefaultRegion($request->user());

        return view('creator.directory', [
            'creators' => $creatorDirectoryService->paginateCreators(
                $gameVersion,
                $userOrDefaultRegion,
                $search,
                $category?->id,
                $dungeon,
                $sort,
            ),
            'search'           => $search,
            'categories'       => DungeonRouteCollectionCategory::all(),
            'selectedCategory' => $category,
            'selectedDungeon'  => $dungeon,
            'sort'             => $sort,
            'statsSeason'      => $creatorDirectoryService->getStatsSeason($gameVersion, $userOrDefaultRegion),
        ]);
    }
}
