<?php

namespace App\Http\Requests\DungeonRoute;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Season;
use App\Models\Team;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The route table's server-side paging request. Only the scope constraints are validated here; the
 * DataTables parameters (columns, order, start, length, requirements, tags, ...) are read leniently
 * by the controller and the column handlers because the tables send placeholder values for filters
 * they do not render.
 */
class AjaxDungeonRouteListFormRequest extends FormRequest
{
    /**
     * Listing a team's routes exempts the query from the published state filter, so only a member of that team
     * (TeamPolicy::edit) may ask for it.
     */
    public function authorize(): Response
    {
        $team = $this->team();

        return $team === null ? Response::allow() : Gate::inspect('edit', $team);
    }

    /**
     * The team whose routes a logged-in caller lists, or null when the request does not name one.
     */
    public function team(): ?Team
    {
        return once(function (): ?Team {
            $teamPublicKey = $this->input('team_public_key');
            if ($this->user() === null || !is_string($teamPublicKey) || $teamPublicKey === '') {
                return null;
            }

            return Team::query()->where('public_key', $teamPublicKey)->firstOrFail();
        });
    }

    public function gameVersion(): ?GameVersion
    {
        return once(function (): ?GameVersion {
            $gameVersionId = $this->validated('game_version_id');

            return $gameVersionId === null ? null : GameVersion::findOrFail((int)$gameVersionId);
        });
    }

    public function season(): ?Season
    {
        return once(function (): ?Season {
            $seasonId = $this->validated('season_id');

            return $seasonId === null ? null : Season::findOrFail((int)$seasonId);
        });
    }

    /**
     * @return Collection<int, Dungeon>|null Null when the request does not limit the dungeons.
     */
    public function dungeons(): ?Collection
    {
        return once(function (): ?Collection {
            $dungeonIds = $this->validated('dungeon_ids');

            return $dungeonIds === null ? null : Dungeon::query()->whereIn('id', $dungeonIds)->get();
        });
    }

    /**
     * Whether every listed route carries its enemy forces per pull. It costs a grouped query over the
     * page, so only a caller that draws them asks for it.
     */
    public function wantsPullForces(): bool
    {
        return (bool)$this->validated('with_pull_forces');
    }

    /**
     * Whether every listed route carries the key its author timed of the dungeon. Like the pull forces, it costs a query over the page.
     */
    public function wantsTimedByAuthor(): bool
    {
        return (bool)$this->validated('with_timed_by_author');
    }

    /**
     * @return array<string, array<int, string|Rule>|string|Rule>
     */
    public function rules(): array
    {
        return [
            'game_version_id'      => ['nullable', 'integer', Rule::exists(GameVersion::class, 'id')],
            'season_id'            => ['nullable', 'integer', Rule::exists(Season::class, 'id')],
            'dungeon_ids'          => ['nullable', 'array', 'min:1'],
            'dungeon_ids.*'        => ['integer', 'distinct', Rule::exists(Dungeon::class, 'id')],
            'with_pull_forces'     => ['nullable', 'boolean'],
            'with_timed_by_author' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'game_version_id.exists' => __('validation.custom.route_list_game_version_id.exists'),
            'season_id.exists'       => __('validation.custom.route_list_season_id.exists'),
            'dungeon_ids.min'        => __('validation.custom.route_list_dungeon_ids.min'),
            'dungeon_ids.*.exists'   => __('validation.custom.route_list_dungeon_ids.exists'),
        ];
    }
}
