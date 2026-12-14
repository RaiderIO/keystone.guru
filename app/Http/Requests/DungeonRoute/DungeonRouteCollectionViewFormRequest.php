<?php

namespace App\Http\Requests\DungeonRoute;

use App\Models\DungeonRoute\DungeonRouteCollection;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The public page of the bound collection.
 */
class DungeonRouteCollectionViewFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        /** @var DungeonRouteCollection $dungeonRouteCollection */
        $dungeonRouteCollection = $this->route('dungeonRouteCollection');

        return Gate::inspect('view', $dungeonRouteCollection);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
