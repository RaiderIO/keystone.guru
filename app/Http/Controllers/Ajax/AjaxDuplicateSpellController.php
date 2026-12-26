<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\Spell\AjaxDuplicateSpellChoiceFormRequest;
use App\Service\Spell\DuplicateSpellServiceInterface;
use Illuminate\Http\Response;

class AjaxDuplicateSpellController extends Controller
{
    public function update(
        AjaxDuplicateSpellChoiceFormRequest $request,
        DuplicateSpellServiceInterface      $duplicateSpellService,
    ): Response {
        $duplicateSpellService->saveChoice($request->shownSpellIds(), $request->hiddenSpellIds());

        return response()->noContent();
    }
}
