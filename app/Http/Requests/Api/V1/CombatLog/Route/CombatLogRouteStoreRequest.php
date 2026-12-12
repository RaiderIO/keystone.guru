<?php

namespace App\Http\Requests\Api\V1\CombatLog\Route;

use App\Models\DungeonRoute\DungeonRoute;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use Illuminate\Support\Facades\Gate;
use Override;

/**
 * A combat log to turn into a route. settings.publicKey names an earlier combat log route to regenerate instead of
 * creating a new one, which only someone allowed to regenerate that route may do.
 */
class CombatLogRouteStoreRequest extends CombatLogRouteRequest
{
    #[Override]
    public function authorize(): bool
    {
        $routeToReplace = $this->getRouteToReplace();

        return $routeToReplace === null || Gate::forUser($this->user())->allows('regenerateFromCombatLog', $routeToReplace);
    }

    /**
     * The combat log route settings.publicKey names, or null when it names none.
     */
    private function getRouteToReplace(): ?DungeonRoute
    {
        return once(function (): ?DungeonRoute {
            $publicKey = $this->input('settings.publicKey');

            // Anything but a string fails validation, which runs after authorize()
            if (!is_string($publicKey)) {
                return null;
            }

            return app(DungeonRouteRepositoryInterface::class)->findCombatLogRouteByPublicKey($publicKey);
        });
    }
}
