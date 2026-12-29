<?php

namespace App\Http\Requests\Team\Concerns;

use App\Models\Team;
use App\Models\Team\TeamLineup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A request with an optional `team_lineup_id`: one of the team's lineups, or nothing for the team's default.
 *
 * @mixin FormRequest
 */
trait ResolvesTeamLineup
{
    public function getTeamLineup(Team $team): ?TeamLineup
    {
        return $this->filled('team_lineup_id')
            ? once(fn(): TeamLineup => $team->lineups()->findOrFail($this->integer('team_lineup_id')))
            : null;
    }

    /**
     * @return array<int, mixed>
     */
    protected function teamLineupIdRules(Team $team): array
    {
        return ['nullable', 'integer', Rule::exists(TeamLineup::class, 'id')->where('team_id', $team->id)];
    }
}
