<?php

use App\Http\Resources\Team\TeamLineupResource;
use App\Models\Team;
use App\Models\Team\TeamLineup;
use App\Models\TeamUser;
use Illuminate\Support\Collection;

/**
 * Rendered with the page, and again by itself after every change.
 *
 * @var Team                        $team
 * @var Collection<int, TeamLineup> $lineups             With `assigned_routes_count`
 * @var Collection<int, int>        $copyableRouteCounts By lineup id: the assigned routes a new lineup can start with
 */
$explanation = match ($lineups->count()) {
    0       => 'none',
    1       => 'one',
    default => 'many',
};

// Read by the dialog. Next to the lineups, because it empties the slot of a member it does not know.
$members = $team->teamUsers->map(static fn(TeamUser $teamUser): array => [
    'userId' => $teamUser->user_id,
    'name'   => $teamUser->user->name,
])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
?>
<div class="team_lineups_content" data-members="{{ json_encode($members) }}">
    <p>{{ __(sprintf('view_team.lineups.explanation_%s', $explanation)) }}</p>

    @if($lineups->isNotEmpty())
        {{-- Safari drops the list role of a list without markers --}}
        <ol class="team_lineups_list" role="list">
            @foreach($lineups as $lineup)
                <li class="team_lineups_item" data-lineup="{{ json_encode(new TeamLineupResource($lineup)) }}"
                    data-assigned-routes="{{ $lineup->assigned_routes_count }}" data-copyable-routes="{{ $copyableRouteCounts->get($lineup->id, 0) }}">
                    @if($lineups->count() > 1)
                        <div class="team_lineups_order">
                            @foreach(['up' => $loop->first, 'down' => $loop->last] as $direction => $isAtTheEnd)
                                <button type="button" id="team_lineup_{{ $direction }}_{{ $lineup->id }}" class="btn btn-secondary btn-sm team_lineups_move"
                                        data-direction="{{ $direction }}" aria-disabled="{{ $isAtTheEnd ? 'true' : 'false' }}">
                                    <i class="fas fa-arrow-{{ $direction }}" aria-hidden="true"></i>
                                    <span class="visually-hidden">{{ __(sprintf('view_team.lineups.move_%s', $direction), ['name' => $lineup->name]) }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endif
                    <div class="team_lineups_text">
                        <h3 class="h6 mb-1">{{ $lineup->name }}</h3>
                        <ul class="team_lineups_party" role="list">
                            @foreach($lineup->slots as $slot)
                                <?php $specializationName = __('view_team.lineups.specialization_of_class', [
                                    'specialization' => __($slot->characterClassSpecialization->name),
                                    'class'          => __($slot->characterClass->name),
                                ]); ?>
                                <li>
                                    <img src="{{ $slot->characterClassSpecialization->icon_url }}" width="24" height="24"
                                         alt="{{ $slot->user === null ? '' : $specializationName }}" title="{{ $specializationName }}">
                                    {{ $slot->user->name ?? $specializationName }}
                                </li>
                            @endforeach
                        </ul>
                        <p class="team_lineups_routes mb-0">
                            {{ trans_choice('view_team.lineups.assigned_routes', $lineup->assigned_routes_count) }}
                        </p>
                    </div>
                    <div class="team_lineups_actions">
                        <button type="button" id="team_lineup_edit_{{ $lineup->id }}" class="btn btn-secondary btn-sm team_lineups_edit">
                            <i class="fas fa-edit" aria-hidden="true"></i> {{ __('view_team.lineups.edit') }}
                            <span class="visually-hidden">{{ $lineup->name }}</span>
                        </button>
                        <button type="button" id="team_lineup_delete_{{ $lineup->id }}" class="btn btn-secondary btn-sm team_lineups_delete">
                            <i class="fas fa-trash" aria-hidden="true"></i> {{ __('view_team.lineups.delete') }}
                            <span class="visually-hidden">{{ $lineup->name }}</span>
                        </button>
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
</div>
