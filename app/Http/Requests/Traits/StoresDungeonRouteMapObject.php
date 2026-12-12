<?php

namespace App\Http\Requests\Traits;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteLimitType;
use App\Models\Floor\Floor;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Validator;

/**
 * A map object a user draws on the dungeon route in the URL: storing one needs edit rights on that route, its floor
 * must be one of the route's dungeon, and a new one must fit under the route's cap for its type.
 */
trait StoresDungeonRouteMapObject
{
    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('edit', $this->getDungeonRoute());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'floor_id.exists' => __('controller.generic.error.floor_not_found_in_dungeon'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                // Only a new object counts against the cap; editing one on a route at its cap must still work
                if ($validator->errors()->isNotEmpty() || $this->route($this->getMapObjectRouteParameter()) !== null) {
                    return;
                }

                $dungeonRouteLimitType = $this->getDungeonRouteLimitType();
                if ($dungeonRouteLimitType->isReachedFor($this->getDungeonRoute())) {
                    $validator->errors()->add('limit', $dungeonRouteLimitType->getLimitReachedMessage());
                }
            },
        ];
    }

    public function getDungeonRoute(): DungeonRoute
    {
        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = $this->route('dungeonRoute');

        return $dungeonRoute;
    }

    abstract protected function getDungeonRouteLimitType(): DungeonRouteLimitType;

    /**
     * The route parameter holding the object being updated; absent when the request creates one.
     */
    abstract protected function getMapObjectRouteParameter(): string;

    protected function getDungeonRouteFloorExistsRule(): Exists
    {
        return Rule::exists(Floor::class, 'id')->where('dungeon_id', $this->getDungeonRoute()->dungeon_id);
    }
}
