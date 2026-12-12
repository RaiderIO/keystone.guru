<?php

namespace App\Http\Requests\Path;

use App\Http\Requests\Traits\CastInputData;
use App\Http\Requests\Traits\StoresDungeonRouteMapObject;
use App\Models\DungeonRoute\DungeonRouteLimitType;
use App\Models\Path;
use App\Models\Polyline;
use App\Rules\JsonStringCountRule;
use Illuminate\Foundation\Http\FormRequest;

class APIPathFormRequest extends FormRequest
{
    use CastInputData;
    use StoresDungeonRouteMapObject;

    public function prepareForValidation(): void
    {
        $this->castInputData($this, Path::class);
        $this->castInputData($this, Polyline::class, 'polyline');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'floor_id' => [
                'required',
                $this->getDungeonRouteFloorExistsRule(),
            ],
            'polyline'       => 'required|array',
            'polyline.color' => [
                'required',
                'string',
                'regex:/^#([a-f0-9]{6}|[a-f0-9]{3})$/i',
            ],
            'polyline.color_animated' => [
                'nullable',
                'string',
                'regex:/^#([a-f0-9]{6}|[a-f0-9]{3})$/i',
            ],
            'polyline.weight' => [
                'nullable',
                'int',
            ],
            'polyline.vertices_json' => [
                'json',
                sprintf('max:%d', Polyline::VERTICES_JSON_MAX_LENGTH),
                new JsonStringCountRule(2),
            ],
            'linked_awakened_obelisk_id' => 'nullable|int',
        ];
    }

    protected function getDungeonRouteLimitType(): DungeonRouteLimitType
    {
        return DungeonRouteLimitType::Paths;
    }

    protected function getMapObjectRouteParameter(): string
    {
        return 'path';
    }
}
