<?php

namespace App\Http\Requests\Traits;

use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\Path;
use App\Models\Polyline;
use App\Rules\JsonStringCountRule;
use App\Rules\VerticesJsonRule;
use Illuminate\Validation\Rule;

/**
 * The rules for the nested `polyline` object of a line drawn on a dungeon route. For requests that use
 * StoresDungeonRouteMapObject too.
 */
trait ValidatesDrawnLine
{
    abstract protected function getMapObjectRouteParameter(): string;

    /**
     * Lines stored with a weight of 0 exist, and browsers holding an older bundle still send it for the thinnest line.
     */
    protected function raiseZeroPolylineWeight(): void
    {
        $polyline = $this->input('polyline');

        if (is_array($polyline) && in_array($polyline['weight'] ?? null, [0, '0'], true)) {
            $this->merge(['polyline' => array_merge($polyline, ['weight' => Polyline::WEIGHT_MIN])]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function drawnLineRules(JsonStringCountRule $vertexCountRule): array
    {
        return [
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
                Rule::in($this->getAllowedWeights()),
            ],
            'polyline.vertices_json' => [
                'bail',
                'required',
                'json',
                sprintf('max:%d', Polyline::VERTICES_JSON_MAX_LENGTH),
                $vertexCountRule,
                new VerticesJsonRule(),
            ],
        ];
    }

    /**
     * The weights the editor offers, plus the one the line already has: editing sends that along unchanged.
     *
     * @return list<int>
     */
    private function getAllowedWeights(): array
    {
        $weights = range(Polyline::WEIGHT_MIN, Polyline::WEIGHT_MAX);

        /** @var Arrow|Brushline|Path|null $line */
        $line = $this->route($this->getMapObjectRouteParameter());
        if ($line?->polyline !== null) {
            $weights[] = $line->polyline->weight;
        }

        return $weights;
    }
}
