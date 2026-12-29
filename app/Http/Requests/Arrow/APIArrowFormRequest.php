<?php

namespace App\Http\Requests\Arrow;

use App\Http\Requests\Traits\CastInputData;
use App\Http\Requests\Traits\StoresDungeonRouteMapObject;
use App\Http\Requests\Traits\ValidatesDrawnLine;
use App\Models\Arrow;
use App\Models\DungeonRoute\DungeonRouteLimitType;
use App\Models\Polyline;
use App\Rules\JsonStringCountRule;
use Illuminate\Foundation\Http\FormRequest;

class APIArrowFormRequest extends FormRequest
{
    use CastInputData;
    use StoresDungeonRouteMapObject;
    use ValidatesDrawnLine;

    protected function prepareForValidation(): void
    {
        $this->castInputData($this, Arrow::class);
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
            ...$this->drawnLineRules(new JsonStringCountRule(minCount: 2, maxCount: 2)),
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
