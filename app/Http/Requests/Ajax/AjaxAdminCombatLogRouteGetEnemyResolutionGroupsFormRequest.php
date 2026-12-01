<?php

namespace App\Http\Requests\Ajax;

use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AjaxAdminCombatLogRouteGetEnemyResolutionGroupsFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function dungeon(): Dungeon
    {
        return once(fn() => Dungeon::findOrFail((int)$this->validated('dungeon_id')));
    }

    public function mappingVersion(): MappingVersion
    {
        return once(fn() => MappingVersion::findOrFail((int)$this->validated('mapping_version_id')));
    }

    public function minDistance(): ?float
    {
        $minDistance = $this->validated('min_distance');

        return $minDistance === null || $minDistance === '' ? null : (float)$minDistance;
    }

    /**
     * @return array<string, array<int, string|Rule>|string|Rule>
     */
    public function rules(): array
    {
        return [
            'dungeon_id'         => ['required', 'integer', Rule::exists(Dungeon::class, 'id')],
            'mapping_version_id' => ['required', 'integer', Rule::exists(MappingVersion::class, 'id')],
            'npc_id'             => ['nullable', 'array'],
            'npc_id.*'           => ['integer'],
            'min_distance'       => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
