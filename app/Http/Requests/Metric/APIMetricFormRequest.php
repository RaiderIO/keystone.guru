<?php

namespace App\Http\Requests\Metric;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Metrics\Metric;
use App\Models\Metrics\MetricCategory;
use App\Models\Metrics\MetricTag;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class APIMetricFormRequest extends FormRequest
{
    /**
     * A dungeon route reported through the generic endpoint must still respect the route's own view gate, the same as
     * the dungeon route endpoint - otherwise it's a blanket bypass of that gate. Malformed input is left to validation.
     */
    public function authorize(): Response
    {
        $modelId = filter_var($this->input('model_id'), FILTER_VALIDATE_INT);
        if ($this->input('model_class') !== DungeonRoute::class || $modelId === false) {
            return Response::allow();
        }

        $dungeonRoute = DungeonRoute::find($modelId);
        if ($dungeonRoute === null) {
            return Response::allow();
        }

        return Gate::forUser($this->user())->inspect('view', $dungeonRoute);
    }

    /**
     * @return array<string, array<int, string|Rule>|string|Rule>
     */
    public function rules(): array
    {
        return [
            'id'          => 'int',
            'model_id'    => 'nullable|int',
            'model_class' => ['nullable', 'string', Rule::in(Metric::ALL_MODEL_CLASSES)],
            'category'    => ['required', Rule::enum(MetricCategory::class)],
            'tag'         => ['required', Rule::enum(MetricTag::class)],
            'value'       => ['required', 'int'],
        ];
    }

    public function getCategory(): MetricCategory
    {
        return MetricCategory::from((int)$this->validated('category'));
    }

    public function getTag(): MetricTag
    {
        return MetricTag::from((string)$this->validated('tag'));
    }
}
