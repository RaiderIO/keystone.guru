<?php

namespace App\Http\Requests\Team;

use App\Http\Requests\Team\Concerns\ResolvesCurrentSeason;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Season;
use App\Models\Team\TeamAssignedRoute;
use App\Models\User;
use App\Service\Team\TeamAssignedRouteContinuationServiceInterface;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Brings an assigned route from an earlier season into the current one. When the team has no copy of it yet, that counts as
 * a new route of the user's.
 */
class TeamAssignedRouteContinueFormRequest extends TeamManageAssignedRoutesFormRequest
{
    use ResolvesCurrentSeason {
        getSeason as private findSeason;
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(TeamAssignedRouteContinuationServiceInterface $teamAssignedRouteContinuationService): array
    {
        return [
            function (Validator $validator) use ($teamAssignedRouteContinuationService): void {
                /** @var User $user */
                $user = $this->user();
                /** @var TeamAssignedRoute $assignedRoute */
                $assignedRoute = $this->route('assignedRoute');

                $season       = $this->findSeason();
                $continuation = $season === null ? null : $teamAssignedRouteContinuationService
                    ->getContinuations($this->getTeam(), $user, $season, collect([$assignedRoute]))
                    ->get($assignedRoute->id);

                if ($continuation === null || $continuation->isWaitingForAuthor) {
                    $validator->errors()->add('assigned_route', __('validation.custom.team_assigned_route.cannot_continue'));
                } elseif ($continuation->copy === null && Gate::forUser($user)->denies('create', DungeonRoute::class)) {
                    $validator->errors()->add('assigned_route', __('controller.dungeonroute.continue_in_newer_season.limit_reached'));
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
