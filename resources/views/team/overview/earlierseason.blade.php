<?php

use App\Models\Season;

/**
 * @var Season $earlierSeason
 */
?>
<span class="team_overview_earlier_season">
    <i class="fas fa-history" aria-hidden="true"></i>
    {{ __('view_team.overview.made_for', ['season' => __($earlierSeason->name_long)]) }}
</span>
