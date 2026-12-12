<?php

namespace App\Http\Requests\LiveSession;

use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Starts a live session on a route the user may view - not only their own.
 */
class LiveSessionCreateFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('view', $this->getDungeonRoute());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function getDungeonRoute(): DungeonRoute
    {
        /** @var DungeonRoute */
        return $this->route('dungeonroute');
    }
}
