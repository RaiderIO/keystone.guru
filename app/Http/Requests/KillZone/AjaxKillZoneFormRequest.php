<?php

namespace App\Http\Requests\KillZone;

use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Override;

/**
 * Creates or updates one pull of the route in the URL, which takes edit rights on that route. The kill zone in the
 * URL is a scoped binding, so a pull of another route is not found.
 */
class AjaxKillZoneFormRequest extends APIKillZoneFormRequest
{
    #[Override]
    public function authorize(): Response
    {
        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = $this->route('dungeonRoute');

        return Gate::forUser($this->user())->inspect('edit', $dungeonRoute);
    }

    #[Override]
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            // Names the pull that is being created, so that a repeated request does not create it twice
            'creation_key' => 'nullable|string|alpha_num:ascii|max:64',
        ]);
    }

    /**
     * An id in the body is ignored: without a kill zone in the URL a new one is created.
     */
    #[Override]
    protected function isExistingKillZone(): bool
    {
        return $this->route('killZone') !== null;
    }
}
