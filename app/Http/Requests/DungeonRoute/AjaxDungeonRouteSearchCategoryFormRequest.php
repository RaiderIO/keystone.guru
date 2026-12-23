<?php

namespace App\Http\Requests\DungeonRoute;

use App\Models\Season;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\Rule as RuleContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The routes a discover category page loads after the ones it already shows.
 */
class AjaxDungeonRouteSearchCategoryFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        $season = $this->getSeason();

        return $season === null ? Response::allow() : Gate::inspect('view', [Season::class, $season]);
    }

    /**
     * @return array<string, array<int, string|RuleContract|\Illuminate\Validation\Rules\Exists>>
     */
    public function rules(): array
    {
        return [
            'season'    => ['nullable', 'integer', Rule::exists(Season::class, 'id')],
            'exclude'   => ['nullable', 'array', 'max:50'],
            'exclude.*' => ['string', 'max:32'],
        ];
    }

    /**
     * The season whose category page is open, null on a page without one.
     */
    public function getSeason(): ?Season
    {
        return once(function (): ?Season {
            $seasonId = $this->input('season');

            return is_numeric($seasonId) ? Season::query()->whereKey((int)$seasonId)->first() : null;
        });
    }

    /**
     * @return array<int, string> Public keys of the routes the page showed when it was opened.
     */
    public function getExcludedPublicKeys(): array
    {
        return array_values($this->validated('exclude') ?? []);
    }
}
