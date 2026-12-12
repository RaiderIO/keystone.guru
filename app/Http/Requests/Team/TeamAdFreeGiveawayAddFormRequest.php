<?php

namespace App\Http\Requests\Team;

use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * A team member gives another member of the team one of their ad-free giveaways.
 */
class TeamAdFreeGiveawayAddFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        /** @var Team $team */
        $team = $this->route('team');
        /** @var User $receiver */
        $receiver = $this->route('user');

        $response = Gate::forUser($this->user())->inspect('can-ad-free-giveaway', $team);
        if ($response->denied()) {
            return $response;
        }

        return $team->isUserMember($receiver) ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
