<?php

namespace App\Http\Requests\DungeonRoute;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Override;

/**
 * A page that shows several routes together, named by their public keys in the routeKeys segment of the URL
 * (comma-separated). The hidden query parameter names the routes the viewer switched off, the same way.
 *
 * The routes must be 2..max_routes distinct, existing routes of the URL's dungeon on one mapping version; anything
 * else renders an error page that names the offending route by its position in the URL.
 */
class DungeonRouteCompareFormRequest extends DungeonRouteBaseUrlFormRequest
{
    public const string ROUTE_KEY_SEPARATOR = ',';

    public const string HIDDEN_QUERY_PARAMETER = 'hidden';

    private const string ROUTE_KEYS_ERROR_KEY = 'routeKeys';

    /**
     * Every route in the URL that exists must be visible to the viewer. Runs before validation, so no validation
     * message ever describes a route the viewer may not see.
     */
    #[Override]
    public function authorize(): bool
    {
        // Validation rejects the URL anyway; loading every route it names would let it fetch arbitrarily many
        if (count($this->getRouteKeys()) > (int)config('keystoneguru.dungeon_route_compare.max_routes')) {
            return true;
        }

        return $this->findDungeonRoutes()->every(
            fn(DungeonRoute $dungeonRoute): bool => Gate::forUser($this->user())->allows($this->getAbility(), $dungeonRoute),
        );
    }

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
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach ($this->getRouteKeyErrors() as $error) {
                    $validator->errors()->add(self::ROUTE_KEYS_ERROR_KEY, $error);
                }
            },
        ];
    }

    /**
     * @return list<string> The public keys in the URL, in their order
     */
    public function getRouteKeys(): array
    {
        return once(fn() => self::splitRouteKeys((string)$this->route('routeKeys')));
    }

    /**
     * @return Collection<int, DungeonRoute> The routes in the URL, in its order
     */
    public function getDungeonRoutes(): Collection
    {
        return once(function (): Collection {
            $dungeonRoutes = $this->findDungeonRoutes();

            return collect($this->getRouteKeys())
                ->map(static fn(string $routeKey): ?DungeonRoute => $dungeonRoutes->get($routeKey))
                ->filter()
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
     * The policy ability every route in the URL needs.
     */
    protected function getAbility(): string
    {
        return 'view';
    }

    /**
     * @throws HttpResponseException
     */
    #[Override]
    protected function failedValidation(Validator $validator): never
    {
        throw new HttpResponseException(response()->view('dungeonroute.compareinvalid', [
            'messages' => $validator->errors()->all(),
        ], 422));
    }

    /**
     * @return list<string> Why the routes in the URL cannot be shown together, empty when they can
     */
    private function getRouteKeyErrors(): array
    {
        $routeKeys = $this->getRouteKeys();
        $maxRoutes = (int)config('keystoneguru.dungeon_route_compare.max_routes');

        if (count($routeKeys) < 2) {
            return [__('validation.custom.dungeon_route_compare.too_few_routes')];
        }

        if (count($routeKeys) > $maxRoutes) {
            return [__('validation.custom.dungeon_route_compare.too_many_routes', ['max' => $maxRoutes])];
        }

        /** @var Dungeon $dungeon */
        $dungeon       = $this->route('dungeon');
        $dungeonRoutes = $this->findDungeonRoutes();

        $errors                = [];
        $seenRouteKeys         = [];
        $firstMappingVersionId = null;
        foreach ($routeKeys as $index => $routeKey) {
            $position = $index + 1;

            if (in_array($routeKey, $seenRouteKeys, true)) {
                $errors[] = __('validation.custom.dungeon_route_compare.duplicate_route', ['position' => $position]);

                continue;
            }
            $seenRouteKeys[] = $routeKey;

            $dungeonRoute = $dungeonRoutes->get($routeKey);
            if ($dungeonRoute === null) {
                $errors[] = __('validation.custom.dungeon_route_compare.route_not_found', ['position' => $position]);

                continue;
            }

            if ($dungeonRoute->dungeon_id !== $dungeon->id) {
                $errors[] = __('validation.custom.dungeon_route_compare.other_dungeon', [
                    'position' => $position,
                    'dungeon'  => __($dungeon->name),
                ]);

                continue;
            }

            $firstMappingVersionId ??= $dungeonRoute->mapping_version_id;
            if ($dungeonRoute->mapping_version_id !== $firstMappingVersionId) {
                $errors[] = __('validation.custom.dungeon_route_compare.other_mapping_version', ['position' => $position]);
            }
        }

        return $errors;
    }

    /**
     * @return Collection<string, DungeonRoute> The routes the URL names that exist, keyed by public key
     */
    private function findDungeonRoutes(): Collection
    {
        return once(fn(): Collection => DungeonRoute::query()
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
            ->whereIn('public_key', array_unique($this->getRouteKeys()))
            ->get()
            ->keyBy('public_key'));
    }

    /**
     * @return list<string>
     */
    private static function splitRouteKeys(string $routeKeys): array
    {
        return array_values(array_filter(
            array_map(trim(...), explode(self::ROUTE_KEY_SEPARATOR, $routeKeys)),
            static fn(string $routeKey): bool => $routeKey !== '',
        ));
    }
}
