<?php

use App\Models\Team;

/**
 * @var Team $team
 * @var int  $visibleRouteCount
 */
?>
<div class="tab-pane fade show active" id="overview" role="tabpanel" aria-labelledby="overview_tab">
    <div class="row g-3">
        @foreach([
            'routes' => [__('view_team.edittabs.overview.routes'), $visibleRouteCount],
            'members' => [__('view_team.edittabs.overview.members'), $team->teamUsers->count()],
        ] as $target => [$text, $count])
            <div class="col-sm-6">
                <div class="card text-center">
                    <div class="card-header">
                        {{ $text }}
                    </div>
                    <div class="card-body">
                        <div class="h1">{{ $count }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
