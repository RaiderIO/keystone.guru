<?php

namespace App\Http\Requests\KillZone;

use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Deletes one pull of a route. Edit rights on the route, not delete: team members may not delete someone else's
 * route by deleting its pulls one by one, but may edit it.
 */
class KillZoneDeleteFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = $this->route('dungeonRoute');

        return Gate::forUser($this->user())->inspect('edit', $dungeonRoute);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
