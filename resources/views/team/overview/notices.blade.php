<?php

use App\Service\Team\Dtos\TeamOverview;
use App\Service\Team\Enums\TeamOverviewNotice;

/**
 * @var TeamOverview                   $teamOverview
 * @var array<int, TeamOverviewNotice> $notices
 */
?>
@if($notices !== [])
    <div class="team_overview_notices" role="status">
        <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
        <div>
            @foreach($notices as $notice)
                <p class="mb-0">
                    {{ __(sprintf('view_team.overview.notices.%s', $notice->value), [
                        'lineup'  => $teamOverview->lineup->name ?? __('view_team.overview.assign.scope_team'),
                        'dungeon' => __($teamOverview->dungeon->name),
                        'season'  => __($teamOverview->season->name_long),
                        'min'     => $teamOverview->season->key_level_min,
                        'max'     => $teamOverview->season->key_level_max,
                        'level'   => $teamOverview->keyLevel,
                    ]) }}
                </p>
            @endforeach
        </div>
    </div>
@endif
