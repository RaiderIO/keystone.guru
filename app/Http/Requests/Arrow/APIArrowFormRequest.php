<?php

namespace App\Http\Requests\Arrow;

use App\Http\Requests\Traits\CastInputData;
use App\Http\Requests\Traits\StoresDungeonRouteMapObject;
use App\Models\Arrow;
use App\Models\DungeonRoute\DungeonRouteLimitType;
use App\Models\Polyline;
use App\Rules\JsonStringCountRule;
use Illuminate\Foundation\Http\FormRequest;

class APIArrowFormRequest extends FormRequest
{
    use CastInputData;
    use StoresDungeonRouteMapObject;

    protected function prepareForValidation(): void
    {
        $this->castInputData($this, Arrow::class);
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
                'int',
            ],
            'polyline.vertices_json' => [
                'json',
                sprintf('max:%d', Polyline::VERTICES_JSON_MAX_LENGTH),
                new JsonStringCountRule(minCount: 2, maxCount: 2),
            ],
        ];
    }

    protected function getDungeonRouteLimitType(): DungeonRouteLimitType
    {
        return DungeonRouteLimitType::Arrows;
    }

    protected function getMapObjectRouteParameter(): string
    {
        return 'arrow';
    }
}
