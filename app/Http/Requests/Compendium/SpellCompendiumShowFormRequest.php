<?php

namespace App\Http\Requests\Compendium;

use App\Models\Spell\Spell;
use App\Service\Spell\DuplicateSpellServiceInterface;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The compendium page of the spell in the URL. A spell hidden on the map is not found, unless its NPCs show another one
 * of the same name instead.
 */
class SpellCompendiumShowFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        return $this->spell()->hidden_on_map && $this->spellShownInstead() === null ? Response::denyAsNotFound() : Response::allow();
    }

    /**
     * The spell to send the visitor to; null when the spell in the URL has its own page.
     */
    public function spellShownInstead(): ?Spell
    {
        return once(fn(): ?Spell => $this->spell()->hidden_on_map
            ? app(DuplicateSpellServiceInterface::class)->getSpellShownInstead($this->spell())
            : null);
    }

    private function spell(): Spell
    {
        /** @var Spell $spell */
        $spell = $this->route('spell');

        return $spell;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
