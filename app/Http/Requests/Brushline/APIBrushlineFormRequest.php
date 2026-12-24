<?php

namespace App\Http\Requests\Brushline;

use App\Http\Requests\Traits\CastInputData;
use App\Http\Requests\Traits\StoresDungeonRouteMapObject;
use App\Http\Requests\Traits\ValidatesDrawnLine;
use App\Models\Brushline;
use App\Models\DungeonRoute\DungeonRouteLimitType;
use App\Models\Polyline;
use App\Rules\JsonStringCountRule;
use Illuminate\Foundation\Http\FormRequest;

class APIBrushlineFormRequest extends FormRequest
{
    use CastInputData;
    use StoresDungeonRouteMapObject;
    use ValidatesDrawnLine;

    protected function prepareForValidation(): void
    {
        $this->castInputData($this, Brushline::class);
        $this->castInputData($this, Polyline::class, 'polyline');
        $this->raiseZeroPolylineWeight();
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
            ...$this->drawnLineRules(new JsonStringCountRule(2)),
        ];
    }

    protected function getDungeonRouteLimitType(): DungeonRouteLimitType
    {
        return DungeonRouteLimitType::Brushlines;
    }

    protected function getMapObjectRouteParameter(): string
    {
        return 'brushline';
    }
}
