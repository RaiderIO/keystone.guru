<?php

use App\Models\Tags\TagCategory;
use App\Models\Team;

/**
 * @var Team   $team
 * @var string $routePublishingTableInlineId
 */
?>
{{-- Every section keeps the anchor it had as a tab of its own: common/general/menuitemsanchor opens the tab around it --}}
<div class="tab-pane fade" id="settings" role="tabpanel" aria-labelledby="settings_tab">
    <section id="details" class="team_settings_section">
        <h2 class="h4">
            {{ __('view_team.edittabs.details.title') }}
        </h2>

        @include('common.team.details', ['model' => $team])
    </section>

    <section id="team_tags" class="team_settings_section">
        <span id="teamtags"></span>
        <h2 class="h4">
            {{ __('view_team.edittabs.tags.title') }}
        </h2>
        <p>
            {{ __('view_team.edittabs.tags.description') }}
        </p>

        @include('common.tag.manager', ['context' => $team, 'category' => TagCategory::DUNGEON_ROUTE_TEAM])
    </section>

    <section id="route_publishing" class="team_settings_section">
        <span id="routepublishing"></span>
        <h2 class="h4">
            {{ __('view_team.edittabs.routepublishing.title') }}
        </h2>
        <p>
            {{ __('view_team.edittabs.routepublishing.description') }}
        </p>
        @component('common.general.alert', ['type' => 'info', 'name' => 'team-route-publishing-timezone-warning'])
            {!! __('view_team.edittabs.routepublishing.timezone_warning', [
                'link' => sprintf('<a href="%s" target="_blank">%s</a>', route('profile.edit'), __('view_team.edittabs.routepublishing.profile_link'))
            ]) !!}
        @endcomponent

        @include('common.dungeonroute.table', [
            'inlineId' => $routePublishingTableInlineId,
            'view' => 'team_route_publishing',
            'team' => $team,
            'tableId' => 'route_publishing_table',
            'filterButtonId' => 'route_publishing_filter_button',
            'dungeonSelectId' => 'route_publishing_dungeon',
            'affixSelectId' => 'route_publishing_affixes',
            'attributesSelectId' => 'route_publishing_attributes',
            'requirementsSelectId' => 'route_publishing_requirements',
        ])
    </section>
</div>
