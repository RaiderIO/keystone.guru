<?php

namespace App\Http\Requests\EnemyPack;

use App\Http\Requests\Traits\ValidatesMappingPolyline;
use App\Models\Floor\Floor;
use App\Models\Mapping\MapObjectFaction;
use App\Models\Mapping\MapObjectTeeming;
use App\Models\Mapping\MappingVersion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EnemyPackFormRequest extends FormRequest
{
    use ValidatesMappingPolyline;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_merge([
            'id'                 => 'int',
            'mapping_version_id' => [
                'required',
                Rule::exists(MappingVersion::class, 'id'),
            ],
            'floor_id' => [
                'required',
                Rule::exists(Floor::class, 'id'),
            ],
            'group'   => 'nullable|int',
            'teeming' => [
                'nullable',
                Rule::enum(MapObjectTeeming::class),
            ],
            'faction' => [Rule::enum(MapObjectFaction::class)],
            'label'   => 'string',
        ], $this->mappingPolylineRules());
    }
}
