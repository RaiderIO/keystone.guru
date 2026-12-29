<?php

namespace App\Http\Requests\Team;

use App\Http\Requests\Tag\TagFormRequest;
use App\Models\Team;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Override;

/**
 * Creates a tag in a team's tag manager.
 */
class TeamTagFormRequest extends TagFormRequest
{
    #[Override]
    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('manage-tags', $this->getTeam());
    }

    /**
     * The tag manager is on the settings tab of the team's page.
     */
    #[Override]
    protected function getRedirectUrl(): string
    {
        return sprintf('%s#settings', route('team.edit', $this->getTeam()));
    }

    public function getTeam(): Team
    {
        /** @var Team */
        return $this->route('team');
    }
}
