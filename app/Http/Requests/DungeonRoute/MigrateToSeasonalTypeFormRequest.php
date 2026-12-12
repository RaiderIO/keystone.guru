<?php

namespace App\Http\Requests\DungeonRoute;

use App\Http\Requests\Traits\AuthorizesDungeonRoute;
use App\Models\Affix;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MigrateToSeasonalTypeFormRequest extends FormRequest
{
    use AuthorizesDungeonRoute;

    public function authorize(): Response
    {
        return $this->inspectDungeonRoute('migrate');
    }
    /**
     * @return array<string, array<int, string|Rule>|string|Rule>
     */
    public function rules(): array
    {
        return [
            'seasonal_type' => Rule::in(Affix::SEASONAL_AFFIXES),
        ];
    }
}
