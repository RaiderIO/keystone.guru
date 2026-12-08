<?php

namespace App\Http\Controllers\Dungeon;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChangesMapping;
use App\Http\Requests\DungeonFormRequest;
use App\Models\Dungeon;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\ExpansionRepositoryInterface;
use App\Service\Cookies\GuestContext;
use App\Service\Dungeon\DungeonServiceInterface;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;
use Session;

class DungeonController extends Controller
{
    use ChangesMapping;

    /**
     * @return mixed
     *
     * @throws Exception
     */
    public function store(
        DungeonFormRequest           $request,
        DungeonRepositoryInterface   $dungeonRepository,
        ExpansionRepositoryInterface $expansionRepository,
        ?Dungeon                     $dungeon = null,
    ) {
        $validated = $request->validated();

        $validated['expansion_id'] = $expansionRepository->getByKeyOrFail(
            Dungeon::findExpansionByKey($validated['key']) ?? abort(422, sprintf('Unknown dungeon key %s', $validated['key'])),
        )->id;
        $validated['active'] ??= 0;
        $validated['raid'] ??= 0;
        $validated['heatmap_enabled'] ??= 0;
        $validated['speedrun_enabled'] ??= 0;

        $speedrunDifficulties = $validated['speedrun_difficulties'] ?? [];
        unset($validated['speedrun_difficulties']);

        $beforeDungeon = null;
        if ($dungeon === null) {
            $dungeon    = $dungeonRepository->create($validated);
            $saveResult = true;
        } else {
            $beforeDungeon = clone $dungeon;
            $saveResult    = $dungeon->update($validated);
        }

        if ($saveResult) {
            $dungeon->syncSpeedrunDifficulties($speedrunDifficulties);

            $this->mappingChanged($beforeDungeon, $dungeon);
        } else {
            abort(500, 'Unable to save dungeon');
        }

        return $dungeon;
    }

    /**
     * @return View
     */
    public function create(DungeonRepositoryInterface $dungeonRepository): View
    {
        $dungeons            = $dungeonRepository->all()->keyBy('key');
        $availableKeysSelect = collect();
        foreach (Dungeon::allKeysByExpansionKey() as $expansion => $dungeonKeys) {
            $availableKeysForExpansion = collect();
            foreach ($dungeonKeys as $dungeonKey) {
                if (!isset($dungeons[$dungeonKey])) {
                    $availableKeysForExpansion->put($dungeonKey, $dungeonKey);
                }
            }

            if ($availableKeysForExpansion->isNotEmpty()) {
                $availableKeysSelect->put(__(sprintf('expansions.%s.name', $expansion)), $availableKeysForExpansion);
            }
        }

        return view('admin.dungeon.edit', [
            'availableKeysSelect' => $availableKeysSelect,
        ]);
    }

    /**
     * @return View
     */
    public function edit(
        Request                      $request,
        Dungeon                      $dungeon,
        ExpansionRepositoryInterface $expansionRepository,
    ): View {
        return view('admin.dungeon.edit', [
            'expansions' => $expansionRepository->all()->pluck('name', 'id'),
            'dungeon'    => $dungeon,
        ]);
    }

    /**
     * @return View
     *
     * @throws Exception
     */
    public function update(
        DungeonFormRequest           $request,
        Dungeon                      $dungeon,
        DungeonRepositoryInterface   $dungeonRepository,
        ExpansionRepositoryInterface $expansionRepository,
    ) {
        // Store it and show the edit page again
        $dungeon = $this->store($request, $dungeonRepository, $expansionRepository, $dungeon);

        // Message to the user
        Session::flash('status', __('controller.dungeon.flash.dungeon_updated'));

        // Display the edit page
        return $this->edit($request, $dungeon, $expansionRepository);
    }

    /**
     * @throws Exception
     */
    public function savenew(
        DungeonFormRequest           $request,
        DungeonRepositoryInterface   $dungeonRepository,
        ExpansionRepositoryInterface $expansionRepository,
    ): RedirectResponse {
        // Store it and show the edit page
        $dungeon = $this->store($request, $dungeonRepository, $expansionRepository);

        // Message to the user
        Session::flash('status', __('controller.dungeon.flash.dungeon_created'));

        return redirect()->route('admin.dungeon.edit', ['dungeon' => $dungeon]);
    }

    /**
     * Handles the viewing of a collection of items in a table.
     *
     * @return View
     */
    public function get(DungeonRepositoryInterface $dungeonRepository): View
    {
        return view('admin.dungeon.list', [
            'models' => $dungeonRepository->getAllWithMappingVersionsForAdminList(),
        ]);
    }

    public function changeContext(
        Request                 $request,
        Dungeon                 $dungeon,
        DungeonServiceInterface $dungeonService,
    ): RedirectResponse {
        $previousGameVersion = $dungeonService->getDungeonContext(Auth::user(), app(GuestContext::class));
        $dungeonService->setDungeonContext($dungeon, Auth::user(), app(GuestContext::class));

//        // If the referer page's route contains "dungeonroutes" we redirect to the "dungeonroutes" route instead
//        $referer = $request->headers->get('referer');
//        if ($referer) {
//            if (str_contains($referer, sprintf('/routes/%s', $previousGameVersion->key))) {
//                return redirect()->route('dungeonroutes.current');
//            } elseif (str_contains($referer, sprintf('/explore/%s', $previousGameVersion->key))) {
//                return redirect()->route('dungeon.explore.list');
//            }
//        }

        return Redirect::back();
    }
}
