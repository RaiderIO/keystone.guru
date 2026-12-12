<?php

namespace App\Http\Controllers\DungeonRoute;

use App\Http\Controllers\Controller;
use App\Http\Requests\DungeonRoute\Legacy\DungeonRouteLegacyCloneFormRequest;
use App\Http\Requests\DungeonRoute\Legacy\DungeonRouteLegacyEditFormRequest;
use App\Http\Requests\DungeonRoute\Legacy\DungeonRouteLegacyEmbedFormRequest;
use App\Http\Requests\DungeonRoute\Legacy\DungeonRouteLegacyPreviewFormRequest;
use App\Http\Requests\DungeonRoute\Legacy\DungeonRouteLegacyViewFormRequest;
use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Http\RedirectResponse;
use Teapot\StatusCode;

/**
 * Class DungeonRouteLegacyController - contains all deprecated endpoints for dungeonroutes to keep the OG file clean
 *
 * @author Wouter
 *
 * @since 06/06/2022
 */
class DungeonRouteLegacyController extends Controller
{
    public function viewOld(
        DungeonRouteLegacyViewFormRequest $request,
        DungeonRoute                      $dungeonRoute,
    ): RedirectResponse {
        return redirect()->route('dungeonroute.view', [
            'dungeon'      => $dungeonRoute->dungeon,
            'dungeonroute' => $dungeonRoute,
            'title'        => $dungeonRoute->getTitleSlug(),
        ] + $request->validated());
    }

    public function edit(
        DungeonRouteLegacyEditFormRequest $request,
        DungeonRoute                      $dungeonRoute,
    ): RedirectResponse {
        return redirect()->route('dungeonroute.edit', [
            'dungeon'      => $dungeonRoute->dungeon,
            'dungeonroute' => $dungeonRoute,
            'title'        => $dungeonRoute->getTitleSlug(),
        ] + $request->validated());
    }

    public function editFloor(
        DungeonRouteLegacyEditFormRequest $request,
        DungeonRoute                      $dungeonRoute,
        string                            $floorIndex,
    ): RedirectResponse {
        return redirect()->route('dungeonroute.edit.floor', [
            'dungeon'      => $dungeonRoute->dungeon,
            'dungeonroute' => $dungeonRoute,
            'title'        => $dungeonRoute->getTitleSlug(),
            'floorIndex'   => $floorIndex,
        ] + $request->validated());
    }

    public function embedOld(
        DungeonRouteLegacyEmbedFormRequest $request,
        DungeonRoute                       $dungeonRoute,
        string                             $floorIndex = '1',
    ): RedirectResponse {
        return redirect()->route('dungeonroute.embed', array_merge([
            'dungeon'      => $dungeonRoute->dungeon,
            'dungeonroute' => $dungeonRoute,
            'title'        => $dungeonRoute->getTitleSlug(),
            'floorIndex'   => $floorIndex,
        ], $request->validated()));
    }

    public function viewFloorOld(
        DungeonRouteLegacyViewFormRequest $request,
        DungeonRoute                      $dungeonRoute,
        string                            $floorIndex,
    ): RedirectResponse {
        return redirect()->route('dungeonroute.view.floor', [
            'dungeon'      => $dungeonRoute->dungeon,
            'dungeonroute' => $dungeonRoute,
            'title'        => $dungeonRoute->getTitleSlug(),
            'floorIndex'   => $floorIndex,
        ] + $request->validated());
    }

    public function previewOld(
        DungeonRouteLegacyPreviewFormRequest $request,
        DungeonRoute                         $dungeonRoute,
        string                               $floorIndex,
    ): RedirectResponse {
        return redirect()->route('dungeonroute.preview', [
            'dungeon'      => $dungeonRoute->dungeon,
            'dungeonroute' => $dungeonRoute,
            'title'        => $dungeonRoute->getTitleSlug(),
            'floorIndex'   => $floorIndex,
        ] + $request->validated());
    }

    public function cloneOld(
        DungeonRouteLegacyCloneFormRequest $request,
        DungeonRoute                       $dungeonRoute,
    ): RedirectResponse {
        return redirect()->route('dungeonroute.clone', [
            'dungeon'      => $dungeonRoute->dungeon,
            'dungeonroute' => $dungeonRoute,
            'title'        => $dungeonRoute->getTitleSlug(),
        ] + $request->validated(), StatusCode::TEMPORARY_REDIRECT);
    }

    public function claimOld(
        DungeonRouteLegacyViewFormRequest $request,
        DungeonRoute                      $dungeonRoute,
    ): RedirectResponse {
        return redirect()->route('dungeonroute.claim', [
            'dungeon'      => $dungeonRoute->dungeon,
            'dungeonroute' => $dungeonRoute,
            'title'        => $dungeonRoute->getTitleSlug(),
        ] + $request->validated(), StatusCode::TEMPORARY_REDIRECT);
    }
}
