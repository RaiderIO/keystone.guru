<?php

namespace App\Http\Requests\Team;

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Whoever may remove a member, or leave themselves, may see what the team loses with them.
 */
class TeamMemberRemovalImpactFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Team $team */
        $team = $this->route('team');
        /** @var User $member */
        $member = $this->route('user');

        return Gate::forUser($this->user())->allows('remove-member', [$team, $member]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
