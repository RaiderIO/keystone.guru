<?php

namespace App\Http\Requests\KillZone;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\KillZone\KillZone;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;
use Override;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Saves a batch of pulls of the route in the URL, which takes edit rights on that route. A kill zone the batch names
 * by id must be one of the route's own: a pull of another route is not found through this one.
 */
class AjaxKillZoneMassFormRequest extends APIKillZoneMassFormRequest
{
    #[Override]
    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('edit', $this->getDungeonRoute());
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $killZoneIds = array_values(array_filter(
                    array_column((array)$this->input('killzones', []), 'id'),
                    static fn(mixed $id): bool => $id !== null,
                ));

                if ($killZoneIds !== [] && KillZone::query()
                    ->whereIn('id', $killZoneIds)
                    ->where('dungeon_route_id', '!=', $this->getDungeonRoute()->id)
                    ->exists()) {
                    throw new NotFoundHttpException();
                }
            },
        ];
    }

    private function getDungeonRoute(): DungeonRoute
    {
        /** @var DungeonRoute */
        return $this->route('dungeonRoute');
    }
}
