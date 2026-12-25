<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\Spell\AjaxSpellUpdateFormRequest;
use App\Models\Spell\Spell;
use App\Service\Spell\DuplicateSpellServiceInterface;

class AjaxSpellController extends Controller
{
    public function update(
        AjaxSpellUpdateFormRequest     $request,
        Spell                          $spell,
        DuplicateSpellServiceInterface $duplicateSpellService,
    ): Spell {
        $attributes = $request->validated();
        if (isset($attributes['hidden_on_map'])) {
            $attributes['visibility_set_by_admin_at'] = now();
            $attributes['duplicate_of_spell_id']      = null;
        }

        $spell->update($attributes);
        $duplicateSpellService->forgetCandidateCount();

        return $spell;
    }
}
