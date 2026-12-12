<?php

namespace App\Http\Requests\DungeonRoute\Legacy;

use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * A legacy URL only redirects to the canonical one, and only for a viewer who may do there what the URL is for -
 * answering anyone else with the redirect would disclose the route's title.
 */
trait AuthorizesLegacyDungeonRoute
{
    /**
     * Throws on a denial rather than returning false, which would lose the policy's message and status.
     *
     * @throws AuthorizationException
     */
    public function authorize(): bool
    {
        Gate::forUser($this->user())->authorize($this->getAbility(), [
            $this->getDungeonRoute(),
            ...$this->getAbilityArguments(),
        ]);

        return true;
    }

    /**
     * The DungeonRoutePolicy ability the canonical URL needs.
     */
    abstract protected function getAbility(): string;

    /**
     * @return list<mixed> What the ability takes after the route
     */
    protected function getAbilityArguments(): array
    {
        return [];
    }

    private function getDungeonRoute(): DungeonRoute
    {
        /** @var DungeonRoute */
        return $this->route('dungeonRoute');
    }
}
