<?php

namespace App\Http\Requests\DungeonRoute;

use App\Models\Expansion;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The discover page of the expansion in the URL.
 */
class DungeonRouteDiscoverExpansionFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        /** @var Expansion $expansion */
        $expansion = $this->route('expansion');

        return Gate::inspect('view', $expansion);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
