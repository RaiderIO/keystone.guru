<?php

namespace App\Http\Requests\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Deletes several routes at once; `dungeon_routes[]` carries their public keys.
 */
class AjaxDungeonRouteDeleteBulkFormRequest extends FormRequest
{
    /**
     * Each route costs a dozen-plus queries across two connections plus its thumbnail files, so one request
     * only ever deletes this many; the drawer sends consecutive batches beyond it.
     */
    public const int MAX_DUNGEON_ROUTES = 100;

    /**
     * Every route is authorized before any of them is deleted, so a request holding one route the caller may not
     * delete deletes nothing at all. Runs before validation: input that is no list of keys, or too long a list, is
     * left for validation to reject.
     */
    public function authorize(): Response
    {
        $publicKeys = $this->input('dungeon_routes');
        if (!is_array($publicKeys) || count($publicKeys) > self::MAX_DUNGEON_ROUTES) {
            return Response::allow();
        }

        foreach ($this->findDungeonRoutes(array_filter($publicKeys, is_string(...))) as $dungeonRoute) {
            $response = Gate::inspect('delete', $dungeonRoute);
            if ($response->denied()) {
                return $response;
            }
        }

        return Response::allow();
    }

    /**
     * The posted routes, in posted order, with the relations the delete path reads on a collection of routes.
     * The order is the caller's: a batch that cannot be finished stops at a route the caller can point at,
     * rather than at an arbitrary one.
     *
     * @return Collection<int, DungeonRoute>
     */
    public function dungeonRoutes(): Collection
    {
        /** @var array<int, string> $publicKeys */
        $publicKeys = $this->validated('dungeon_routes') ?? [];

        return $this->findDungeonRoutes($publicKeys);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'dungeon_routes'   => ['required', 'array', sprintf('max:%d', self::MAX_DUNGEON_ROUTES)],
            'dungeon_routes.*' => [
                'required',
                'string',
                'distinct',
                Rule::exists('dungeon_routes', 'public_key')
                    // A sandbox route expires on its own and is nobody's to delete; the column is 0 on some
                    // rows and NULL on others, the same pair the route listing matches on
                    ->where(static fn(Builder $query) => $query->where('expires_at', 0)->orWhereNull('expires_at')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'dungeon_routes.required'   => __('validation.custom.delete_bulk_dungeon_routes.required'),
            'dungeon_routes.max'        => __('validation.custom.delete_bulk_dungeon_routes.max'),
            'dungeon_routes.*.exists'   => __('validation.custom.delete_bulk_dungeon_routes.exists'),
            'dungeon_routes.*.distinct' => __('validation.custom.delete_bulk_dungeon_routes.distinct'),
        ];
    }

    /**
     * @param  array<int, string>            $publicKeys
     * @return Collection<int, DungeonRoute>
     */
    private function findDungeonRoutes(array $publicKeys): Collection
    {
        return once(function () use ($publicKeys): Collection {
            if ($publicKeys === []) {
                return collect();
            }

            $dungeonRoutes = DungeonRoute::query()
                ->with(['team'])
                ->whereIn('public_key', $publicKeys)
                ->get()
                ->keyBy('public_key');

            return collect($publicKeys)
                ->map(static fn(string $publicKey): ?DungeonRoute => $dungeonRoutes->get($publicKey))
                ->filter()
                ->values();
        });
    }
}
