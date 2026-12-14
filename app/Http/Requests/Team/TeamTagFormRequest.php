<?php

namespace App\Http\Requests\Team;

use App\Http\Requests\Tag\TagFormRequest;
use App\Models\Team;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Override;

/**
 * Creates a tag in a team's tag manager, which every member may use.
 */
class TeamTagFormRequest extends TagFormRequest
{
    #[Override]
    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('edit', $this->getTeam());
    }

    public function getTeam(): Team
    {
        /** @var Team */
        return $this->route('team');
    }
}
