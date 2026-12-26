<?php

namespace App\Http\Requests\Team;

use App\Http\Requests\Team\Concerns\ResolvesCurrentSeason;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Season;
use App\Models\Team\TeamAgreedRoute;
use App\Models\User;
use App\Service\Team\TeamAgreedRouteContinuationServiceInterface;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Brings an agreed route from an earlier season into the current one. When the team has no copy of it yet, that counts as
 * a new route of the user's.
 */
class TeamAgreedRouteContinueFormRequest extends TeamManageAgreedRoutesFormRequest
{
    use ResolvesCurrentSeason {
        getSeason as private findSeason;
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(TeamAgreedRouteContinuationServiceInterface $teamAgreedRouteContinuationService): array
    {
        return [
            function (Validator $validator) use ($teamAgreedRouteContinuationService): void {
                /** @var User $user */
                $user = $this->user();
                /** @var TeamAgreedRoute $agreedRoute */
                $agreedRoute = $this->route('agreedRoute');

                $season       = $this->findSeason();
                $continuation = $season === null ? null : $teamAgreedRouteContinuationService
                    ->getContinuations($this->getTeam(), $user, $season, collect([$agreedRoute]))
                    ->get($agreedRoute->id);

                if ($continuation === null || $continuation->isWaitingForAuthor) {
                    $validator->errors()->add('agreed_route', __('validation.custom.team_agreed_route.cannot_continue'));
                } elseif ($continuation->copy === null && Gate::forUser($user)->denies('create', DungeonRoute::class)) {
                    $validator->errors()->add('agreed_route', __('controller.dungeonroute.continue_in_newer_season.limit_reached'));
                }
            },
        ];
    }

    /**
     * Without one the request is not valid.
     */
    public function getSeason(): Season
    {
        return $this->findSeason() ?? throw new \LogicException('There is no current season');
    }
}
