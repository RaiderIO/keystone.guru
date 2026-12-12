<?php

namespace App\Http\Requests\Compendium;

use App\Models\Spell\Spell;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The compendium page of the spell in the URL. A spell hidden on the map is not found.
 */
class SpellCompendiumShowFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        /** @var Spell $spell */
        $spell = $this->route('spell');

        return $spell->hidden_on_map ? Response::denyAsNotFound() : Response::allow();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
