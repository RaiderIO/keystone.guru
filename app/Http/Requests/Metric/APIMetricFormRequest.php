<?php

namespace App\Http\Requests\Metric;

use App\Models\Metrics\Metric;
use App\Models\Metrics\MetricCategory;
use App\Models\Metrics\MetricTag;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class APIMetricFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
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
