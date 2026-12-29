<?php

namespace App\Http\Requests\Polygon;

use App\Http\Requests\Traits\CastInputData;
use App\Http\Requests\Traits\StoresDungeonRouteMapObject;
use App\Models\DungeonRoute\DungeonRouteLimitType;
use App\Models\Polygon;
use App\Models\Polyline;
use App\Rules\JsonStringCountRule;
use App\Rules\VerticesJsonRule;
use Illuminate\Foundation\Http\FormRequest;

class APIPolygonFormRequest extends FormRequest
{
    use CastInputData;
    use StoresDungeonRouteMapObject;

    protected function prepareForValidation(): void
    {
        $this->castInputData($this, Polygon::class);
        $this->castInputData($this, Polyline::class, 'polyline');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'floor_id' => [
                'required',
                'integer',
                $this->getDungeonRouteFloorExistsRule(),
            ],
            'fill_opacity' => [
                'sometimes',
                'required',
                'integer',
                'between:0,100',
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
                'between:1,5',
            ],
            'polyline.vertices_json' => [
                'bail',
                'required',
                'json',
                sprintf('max:%d', Polyline::VERTICES_JSON_MAX_LENGTH),
                new JsonStringCountRule(minCount: Polygon::VERTICES_MIN, maxCount: Polygon::VERTICES_MAX),
                new VerticesJsonRule(),
            ],
        ];
    }

    protected function getDungeonRouteLimitType(): DungeonRouteLimitType
    {
        return DungeonRouteLimitType::Polygons;
    }

    protected function getMapObjectRouteParameter(): string
    {
        return 'polygon';
    }
}
