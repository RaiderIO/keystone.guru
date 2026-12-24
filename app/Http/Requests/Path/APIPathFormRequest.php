<?php

namespace App\Http\Requests\Path;

use App\Http\Requests\Traits\CastInputData;
use App\Http\Requests\Traits\StoresDungeonRouteMapObject;
use App\Http\Requests\Traits\ValidatesDrawnLine;
use App\Models\DungeonRoute\DungeonRouteLimitType;
use App\Models\Path;
use App\Models\Polyline;
use App\Rules\JsonStringCountRule;
use Illuminate\Foundation\Http\FormRequest;

class APIPathFormRequest extends FormRequest
{
    use CastInputData;
    use StoresDungeonRouteMapObject;
    use ValidatesDrawnLine;

    public function prepareForValidation(): void
    {
        $this->castInputData($this, Path::class);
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
