<?php

namespace App\Http\Requests\Team;

use App\Http\Requests\Team\Concerns\ResolvesTeamLineup;
use App\Logic\Structs\KeyLevelRange;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Season\SeasonServiceInterface;
use App\Service\Team\Enums\TeamAgreedRouteRefusal;
use App\Service\Team\TeamAgreedRouteServiceInterface;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Override;

/**
 * Agrees on a route for the team. Leaving out a key level takes it from the route, leaving out the lineup agrees on it
 * as the team's default.
 */
class TeamAgreedRouteFormRequest extends TeamManageAgreedRoutesFormRequest
{
    use ResolvesTeamLineup;

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return [
            // Limited to the team's own routes, so that no answer tells anything about a route of somebody else
            'dungeon_route'  => ['required', 'string', Rule::exists(DungeonRoute::class, 'public_key')->where('team_id', $this->getTeam()->id)],
            'team_lineup_id' => $this->teamLineupIdRules($this->getTeam()),
            'level_min'      => ['nullable', 'integer'],
            'level_max'      => ['nullable', 'integer'],
            // What the moderator chose from: a change somebody else made since is refused instead of overwritten
            'seen_agreed_routes'             => ['nullable', 'array'],
            'seen_agreed_routes.*.id'        => ['required', 'integer'],
            'seen_agreed_routes.*.level_min' => ['required', 'integer'],
            'seen_agreed_routes.*.level_max' => ['required', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    public function messages(): array
    {
        return [
            'dungeon_route.exists'  => TeamAgreedRouteRefusal::RouteNotInTeam->getMessage(),
            'team_lineup_id.exists' => TeamAgreedRouteRefusal::LineupNotInTeam->getMessage(),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(TeamAgreedRouteServiceInterface $teamAgreedRouteService): array
    {
        return [
            function (Validator $validator) use ($teamAgreedRouteService): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $refusal = $teamAgreedRouteService->getRefusal(
                    $this->getTeam(),
                    $this->getDungeonRoute(),
                    $this->getSeason(),
                    $this->getTeamLineup($this->getTeam()),
                    $this->getLevels(),
                );

                if ($refusal !== null) {
                    $validator->errors()->add(match ($refusal) {
                        TeamAgreedRouteRefusal::LineupNotInTeam   => 'team_lineup_id',
                        TeamAgreedRouteRefusal::LevelsNotInSeason => 'level_min',
                        default                                   => 'dungeon_route',
                    }, $refusal->getMessage());
                }
            },
        ];
    }

    public function getDungeonRoute(): DungeonRoute
    {
        return once(fn(): DungeonRoute => DungeonRoute::query()
            ->where('public_key', $this->input('dungeon_route'))
            ->where('team_id', $this->getTeam()->id)
            ->firstOrFail());
    }

    public function getSeason(): ?Season
    {
        return once(fn(): ?Season => app(SeasonServiceInterface::class)
            ->getCurrentSeason(GameServerRegion::getUserOrDefaultRegion($this->user())));
    }

    public function getLevels(): KeyLevelRange
    {
        $season = $this->getSeason();
        // Without a season the request is refused before its levels matter
        $default = $season === null
            ? new KeyLevelRange(0, 0)
            : app(TeamAgreedRouteServiceInterface::class)->getDefaultLevels($this->getDungeonRoute(), $season);

        return new KeyLevelRange(
            $this->filled('level_min') ? $this->integer('level_min') : $default->min,
            $this->filled('level_max') ? $this->integer('level_max') : $default->max,
        );
    }

    /**
     * @return array<int, KeyLevelRange>|null By agreed route id, null when the client did not tell
     */
    public function getSeenLevels(): ?array
    {
        if (!$this->has('seen_agreed_routes')) {
            return null;
        }

        /** @var array<int, array{id: int|string, level_min: int|string, level_max: int|string}> $seenAgreedRoutes */
        $seenAgreedRoutes = $this->input('seen_agreed_routes') ?? [];

        return collect($seenAgreedRoutes)->mapWithKeys(static fn(array $agreedRoute): array => [
            (int)$agreedRoute['id'] => new KeyLevelRange((int)$agreedRoute['level_min'], (int)$agreedRoute['level_max']),
        ])->all();
    }
}
