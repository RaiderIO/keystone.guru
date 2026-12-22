<?php

namespace App\Http\Requests\Team;

use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * A moderator (or higher) changes the team's lineups or agreed routes. Used as is for a request without input.
 */
class TeamManageAgreedRoutesFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows('manage-agreed-routes', $this->getTeam());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function getTeam(): Team
    {
        /** @var Team */
        return $this->route('team');
    }
}
