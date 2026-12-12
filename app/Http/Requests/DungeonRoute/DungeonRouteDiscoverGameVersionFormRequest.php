<?php

namespace App\Http\Requests\DungeonRoute;

use App\Models\GameVersion\GameVersion;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * A discover page of the game version in the URL.
 */
class DungeonRouteDiscoverGameVersionFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('view', $this->getGameVersion());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function getGameVersion(): GameVersion
    {
        /** @var GameVersion */
        return $this->route('gameVersion');
    }
}
