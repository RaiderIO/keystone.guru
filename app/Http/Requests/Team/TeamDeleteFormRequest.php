<?php

namespace App\Http\Requests\Team;

use App\Models\Team;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Deletes a team: only its admin, or a site admin, may.
 */
class TeamDeleteFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('delete', $this->getTeam());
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
