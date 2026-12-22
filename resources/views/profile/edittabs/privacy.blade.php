<?php

use App\Models\User;
use App\Models\UserReport;

/**
 * @var User $user
 */
?>
    <!--suppress HtmlDeprecatedAttribute -->
<div class="tab-pane fade" id="privacy" role="tabpanel" aria-labelledby="privacy-tab">
    <h2 class="h4">
        {{ __('view_profile.edit.privacy') }}
    </h2>

    @include('common.general.messages')

    {{ html()->modelForm($user, 'PATCH', route('profile.updateprivacy', $user->id))->open() }}
    <div class="mb-3{{ $errors->has('analytics_cookie_opt_out') ? ' has-error' : '' }}">
        <div class="form-check">
            {{ html()->checkbox('analytics_cookie_opt_out', $user->analytics_cookie_opt_out, 1)->class('form-check-input') }}
            {{ html()->label(__('view_profile.edit.ga_cookies_opt_out'), 'analytics_cookie_opt_out')->class('form-check-label') }}
        </div>
    </div>
    <div class="mb-3{{ $errors->has('dungeon_view_weeks_opt_out') ? ' has-error' : '' }}">
        <div class="form-check">
            {{ html()->checkbox('dungeon_view_weeks_opt_out', $user->dungeon_view_weeks_opt_out, 1)->class('form-check-input')->attribute('aria-describedby', 'dungeon_view_weeks_opt_out_help') }}
            {{ html()->label(__('view_profile.edit.dungeon_view_weeks_opt_out'), 'dungeon_view_weeks_opt_out')->class('form-check-label') }}
        </div>
        <small id="dungeon_view_weeks_opt_out_help" class="form-text text-muted d-block">
            {{ __('view_profile.edit.dungeon_view_weeks_opt_out_help', ['months' => config('keystoneguru.page_views.dungeon_view_weeks.retention_months')]) }}
        </small>
    </div>
    {{ html()->input('submit')->value(__('view_profile.edit.submit'))->class('btn btn-info') }}
    {{ html()->closeModelForm() }}
</div>

<div class="tab-pane fade" id="reports" role="tabpanel" aria-labelledby="reports-tab">
    <h2 class="h4">
        {{ __('view_profile.edit.reports') }}
    </h2>
    <p>
        {{ __('view_profile.edit.reports_description') }}
    </p>

    <table id="user_reports_table" class="tablesorter default_table table-striped">
        <thead>
        <tr>
            <th width="5%">{{ __('view_profile.edit.reports_table_header_id') }}</th>
            <th width="10%">{{ __('view_profile.edit.reports_table_header_category') }}</th>
            <th width="60%">{{ __('view_profile.edit.reports_table_header_message') }}</th>
            <th width="15%">{{ __('view_profile.edit.reports_table_header_created_at') }}</th>
            <th width="10%">{{ __('view_profile.edit.reports_table_header_status') }}</th>
        </tr>
        </thead>

        <tbody>
        @foreach ($user->reports()->orderByDesc('id')->get() as $report)
                <?php /** @var UserReport $report */ ?>
            <tr>
                <td>{{ $report->id }}</td>
                <td>{{ $report->category }}</td>
                <td>{{ $report->message }}</td>
                <td>{{ $report->contact_ok ? $report->user->email : '-' }}</td>
                <td>{{ $report->created_at }}</td>
                <td>
                    <button class="btn btn-success mark_as_handled_btn" data-id="{{$report->id}}">
                        <i class="fas fa-check-circle"></i> {{ __('view_profile.edit.reports_table_action_handled') }}
                    </button>
                </td>
            </tr>
        @endforeach
        </tbody>

    </table>
</div>
