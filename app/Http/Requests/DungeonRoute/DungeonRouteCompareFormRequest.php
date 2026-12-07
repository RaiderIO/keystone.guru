<?php

namespace App\Http\Requests\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Override;

/**
 * A page that shows several routes together, named by their public keys in the routeKeys segment of the URL
 * (comma-separated). The hidden query parameter names the routes the viewer switched off, the same way.
 */
class DungeonRouteCompareFormRequest extends DungeonRouteBaseUrlFormRequest
{
    public const string ROUTE_KEY_SEPARATOR = ',';

    public const string HIDDEN_QUERY_PARAMETER = 'hidden';

    /**
     * @return array<string, array<int, string|Rule>|string|Rule>
     */
    #[Override]
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            self::HIDDEN_QUERY_PARAMETER => ['nullable', 'string', 'max:255'],
        ]);
    }

    /**
     * @return list<string> The public keys in the URL, in their order, without duplicates
     */
    public function getRouteKeys(): array
    {
        return once(fn() => self::splitRouteKeys((string)$this->route('routeKeys')));
    }

    /**
     * @return Collection<int, DungeonRoute> The routes in the URL, in its order
     *
     * @throws ModelNotFoundException When a key in the URL names no route
     */
    public function getDungeonRoutes(): Collection
    {
        return once(function (): Collection {
            $routeKeys = $this->getRouteKeys();

            $dungeonRoutes = DungeonRoute::query()
                ->with([
                    'dungeon',
                    'mappingVersion',
                    'author',
                    'faction',
                    'team',
                    'upgradeOfDungeonRoute.dungeon',
                    'enemyRaidMarkers.raidMarker',
                    'affixes.affixes',
                ])
                ->whereIn('public_key', $routeKeys)
                ->get()
                ->keyBy('public_key');

            $missingRouteKeys = array_diff($routeKeys, $dungeonRoutes->keys()->all());
            if (!empty($missingRouteKeys)) {
                throw new ModelNotFoundException()->setModel(DungeonRoute::class, array_values($missingRouteKeys));
            }

            return $dungeonRoutes
                ->sortBy(static fn(DungeonRoute $dungeonRoute): int => (int)array_search($dungeonRoute->public_key, $routeKeys, true))
                ->values();
        });
    }

    /**
     * @return list<string> The public keys of the routes the viewer switched off, limited to the routes in the URL
     */
    public function getHiddenRouteKeys(): array
    {
        return once(fn() => array_values(array_intersect(
            self::splitRouteKeys((string)$this->validated(self::HIDDEN_QUERY_PARAMETER)),
            $this->getRouteKeys(),
        )));
    }

    /**
     * @return list<string>
     */
    private static function splitRouteKeys(string $routeKeys): array
    {
        return array_values(array_unique(array_filter(
            array_map(trim(...), explode(self::ROUTE_KEY_SEPARATOR, $routeKeys)),
            static fn(string $routeKey): bool => $routeKey !== '',
        )));
    }
}
