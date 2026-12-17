<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\Npc\AjaxNpcSpellVisibilityFormRequest;
use App\Models\Npc\NpcSpell;
use App\Service\Npc\NpcSpellVisibilityServiceInterface;
use Illuminate\Http\Response;

class AjaxNpcSpellController extends Controller
{
    public function updateVisibility(
        AjaxNpcSpellVisibilityFormRequest  $request,
        NpcSpellVisibilityServiceInterface $npcSpellVisibilityService,
        NpcSpell                           $npcSpell,
    ): Response {
        $npcSpellVisibilityService->setHiddenForNpcManually($npcSpell, $request->boolean('hidden_for_npc'));

        return response()->noContent();
    }
}
