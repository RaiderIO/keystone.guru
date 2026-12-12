<?php

namespace App\Http\Requests\MapIcon;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\MapIcon;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Deletes a map icon, through either a dungeon route's URL or a mapping version's. An icon attached to a route needs
 * edit rights on that route - edit and not delete, so team members cannot delete each other's map comments; anything
 * else is part of the mapping or a team and admin-only.
 */
class MapIconDeleteFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        $gate    = Gate::forUser($this->user());
        $mapIcon = $this->getMapIcon();

        /** @var DungeonRoute|null $urlDungeonRoute */
        $urlDungeonRoute = $this->route('dungeonRoute');
        if ($urlDungeonRoute !== null && $mapIcon->dungeon_route_id !== null && $mapIcon->dungeon_route_id !== $urlDungeonRoute->id) {
            return Response::denyAsNotFound();
        }

        $deleteResponse = $gate->inspect('delete', $mapIcon);
        if ($deleteResponse->denied() || $mapIcon->dungeonRoute === null) {
            return $deleteResponse;
        }

        return $gate->inspect('edit', $mapIcon->dungeonRoute);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    private function getMapIcon(): MapIcon
    {
        /** @var MapIcon $mapIcon */
        $mapIcon = $this->route('mapIcon');

        return $mapIcon;
    }
}
