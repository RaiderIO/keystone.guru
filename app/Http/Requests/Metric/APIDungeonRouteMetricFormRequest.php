<?php

namespace App\Http\Requests\Metric;

use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Override;

class APIDungeonRouteMetricFormRequest extends APIMetricFormRequest
{
    #[Override]
    public function authorize(): Response
    {
        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = $this->route('dungeonRoute');

        return Gate::forUser($this->user())->inspect('view', $dungeonRoute);
    }

    /**
     * Get the validation rules that apply to the request.
     */
    #[Override]
    /**

     * @return array<string, array<int, string|Rule>|string|Rule>
     */

    public function rules(): array
    {
        $rules = parent::rules();

        unset($rules['model_id']);
        unset($rules['model_class']);

        return $rules;
    }
}
