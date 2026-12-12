<?php

namespace App\Http\Requests\DungeonRoute;

use App\Http\Requests\Traits\AuthorizesDungeonRoute;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

/**
 * An action on one bound dungeon route that takes no input and needs one policy ability on it.
 */
abstract class DungeonRouteAbilityFormRequest extends FormRequest
{
    use AuthorizesDungeonRoute;

    public function authorize(): Response
    {
        return $this->inspectDungeonRoute($this->getAbility());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    abstract protected function getAbility(): string;
}
