<?php

namespace App\Http\Requests\Heatmap;

use App\Models\Affix;
use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\Dungeon;
use App\Models\Spell\Spell;
use Illuminate\Validation\Rule;
use Override;

/**
 * Used when the heatmaps request data from the backend.
 */
class AjaxGetDataFormRequest extends ExploreUrlFormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    #[Override]
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    #[Override]
    /**

     * @return array<string, array<int, string|Rule>|string|Rule>
     */

    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'dungeonId' => [
                'required',
                Rule::exists(Dungeon::class, 'id'),
            ],
            // These are overrides since it's easier to split the csv as an array for this endpoint
            'includeAffixIds' => [
                'nullable',
                'array',
            ],
            'includeAffixIds.*' => [
                'integer',
                Rule::exists(Affix::class, 'affix_id'),
            ],
            'includeClassIds' => [
                'nullable',
                'array',
            ],
            'includeClassIds.*' => [
                'integer',
                Rule::exists(CharacterClass::class, 'class_id'),
            ],
            'includeSpecIds' => [
                'nullable',
                'array',
            ],
            'includeSpecIds.*' => [
                'integer',
                Rule::exists(CharacterClassSpecialization::class, 'specialization_id'),
            ],
            'includePlayerDeathClassIds' => [
                'nullable',
                'array',
            ],
            'includePlayerDeathClassIds.*' => [
                'integer',
                Rule::exists(CharacterClass::class, 'class_id'),
            ],
            'includePlayerDeathSpecIds' => [
                'nullable',
                'array',
            ],
            'includePlayerDeathSpecIds.*' => [
                'integer',
                Rule::exists(CharacterClassSpecialization::class, 'specialization_id'),
            ],
            'includePlayerSpellIds'   => ['nullable', 'array'],
            'includePlayerSpellIds.*' => ['integer', Rule::exists(Spell::class, 'id')],
        ]);
    }

    #[Override]
    protected function getDungeon(): ?Dungeon
    {
        return once(fn(): ?Dungeon => Dungeon::query()->find((int)$this->input('dungeonId')));
    }
}
