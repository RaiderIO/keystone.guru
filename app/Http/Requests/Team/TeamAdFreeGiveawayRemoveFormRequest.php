<?php

namespace App\Http\Requests\Team;

use App\Http\Requests\Patreon\AdFreeGiveawayRemoveFormRequest;
use App\Models\Team;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Override;

/**
 * A team member takes back the ad-free giveaway they gave another member of the team.
 */
class TeamAdFreeGiveawayRemoveFormRequest extends AdFreeGiveawayRemoveFormRequest
{
    #[Override]
    public function authorize(): Response
    {
        /** @var Team $team */
        $team = $this->route('team');

        $response = Gate::forUser($this->user())->inspect('can-ad-free-giveaway', $team);
        if ($response->denied()) {
            return $response;
        }

        return parent::authorize();
    }

    #[Override]
    protected function getNoGiveawayMessage(): string
    {
        return 'Unable to remove ad-free giveaway - user does not have any at the moment.';
    }
}
