<?php

use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\Team;
use App\Models\Team\TeamLineup;
use App\Models\TeamUser;
use Illuminate\Support\Collection;

/**
 * @var Team                            $team
 * @var Collection<int, TeamLineup>     $lineups
 * @var string                          $overviewInlineId
 * @var Collection<int, CharacterClass> $classes
 */
?>
@include('common.general.inline', ['path' => 'team/edittabs/lineups', 'options' => [
    'lineupUrl' => route('ajax.team.lineup.create', ['team' => $team->public_key]),
    'overviewInlineId' => $overviewInlineId,
    'settingsTabSelector' => '#settings_tab',
    'rootSelector' => '#team_lineups',
    'contentSelector' => '.team_lineups_content',
    'statusSelector' => '#team_lineups_status',
    'newSelector' => '.team_lineups_new',
    'settingsNewSelector' => '#team_lineups_new',
    'overviewSelector' => '#team_overview',
    'dialogSelector' => '#team_lineup_modal',
    'classes' => $classes->map(static fn(CharacterClass $class): array => [
        'id' => $class->id,
        'key' => $class->key,
        'name' => $class->name,
        'specializations' => $class->specializations->map(static fn(CharacterClassSpecialization $specialization): array => [
            'id' => $specialization->id,
            'key' => $specialization->key,
            'name' => $specialization->name,
            'isTank' => $specialization->isTank(),
        ])->values(),
    ])->values(),
    'members' => $team->teamUsers->map(static fn(TeamUser $teamUser): array => [
        'userId' => $teamUser->user_id,
        'name' => $teamUser->user->name,
    ])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
]])

<section id="lineups" class="team_settings_section">
    <h2 class="h4">
        {{ __('view_team.lineups.title') }}
    </h2>

    <div id="team_lineups">
        @include('team.lineups.list', ['lineups' => $lineups])
    </div>
    <div id="team_lineups_status" class="visually-hidden" role="status"></div>

    <button type="button" id="team_lineups_new" class="btn btn-secondary team_lineups_new">
        <i class="fas fa-plus" aria-hidden="true"></i> {{ __('view_team.lineups.new') }}
    </button>
</section>
