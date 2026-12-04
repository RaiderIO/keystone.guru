@extends('layouts.sitepage', ['showAds' => false, 'wide' => true, 'title' => __('view_admin.tools.database.orphanaudit.title')])

@section('header-title', __('view_admin.tools.database.orphanaudit.header'))

@section('content')
    <p class="text-muted">
        {{ __('view_admin.tools.database.orphanaudit.description', ['count' => $relations->count(), 'timeout' => $timeoutSeconds]) }}
    </p>

    <div class="form-check mb-3">
        <input type="checkbox" class="form-check-input" id="orphanaudit_include_combatlog">
        <label class="form-check-label" for="orphanaudit_include_combatlog">
            {{ __('view_admin.tools.database.orphanaudit.include_combatlog', ['count' => $relations->where('combatlog', true)->count()]) }}
        </label>
    </div>

    <div class="mb-2">
        <div class="progress mb-1">
            <div id="orphanaudit_progress_bar"
                 class="progress-bar progress-bar-striped progress-bar-animated"
                 role="progressbar"
                 style="width: 0"
                 aria-valuenow="0"
                 aria-valuemin="0"
                 aria-valuemax="100">
            </div>
        </div>
        <div class="d-flex justify-content-between">
            <small class="text-muted" id="orphanaudit_progress_label">–</small>
            <small class="text-muted">
                {{ __('view_admin.tools.database.orphanaudit.remaining') }}:
                <span id="orphanaudit_remaining_count">–</span>
                &nbsp;&nbsp;
                {{ __('view_admin.tools.database.orphanaudit.elapsed') }}:
                <span id="orphanaudit_timer">00:00:00</span>
            </small>
        </div>
    </div>

    <div class="mb-3" style="display: flex; gap: 8px;">
        <button id="orphanaudit_start_btn" class="btn btn-primary">
            <i class="fas fa-play"></i> {{ __('view_admin.tools.database.orphanaudit.start') }}
        </button>
        <button id="orphanaudit_pause_btn" class="btn btn-warning d-none">
            <i class="fas fa-pause"></i> {{ __('view_admin.tools.database.orphanaudit.pause') }}
        </button>
        <button id="orphanaudit_resume_btn" class="btn btn-warning d-none">
            <i class="fas fa-play"></i> {{ __('view_admin.tools.database.orphanaudit.resume') }}
        </button>
        <button id="orphanaudit_stop_btn" class="btn btn-secondary d-none">
            <i class="fas fa-stop"></i> {{ __('view_admin.tools.database.orphanaudit.stop') }}
        </button>
        <button id="orphanaudit_download_btn" class="btn btn-outline-light ms-auto" disabled>
            <i class="fas fa-download"></i> {{ __('view_admin.tools.database.orphanaudit.download') }}
        </button>
    </div>

    <div class="table-responsive">
        <table class="table table-sm table-striped small">
            <thead>
            <tr>
                <th>{{ __('view_admin.tools.database.orphanaudit.column_relation') }}</th>
                <th>{{ __('view_admin.tools.database.orphanaudit.column_declared_by') }}</th>
                <th>{{ __('view_admin.tools.database.orphanaudit.column_status') }}</th>
                <th class="text-end">{{ __('view_admin.tools.database.orphanaudit.column_orphans') }}</th>
                <th class="text-end">{{ __('view_admin.tools.database.orphanaudit.column_estimated_rows') }}</th>
                <th>{{ __('view_admin.tools.database.orphanaudit.column_top_orphan_values') }}</th>
                <th class="text-end">{{ __('view_admin.tools.database.orphanaudit.column_duration') }}</th>
            </tr>
            </thead>
            <tbody id="orphanaudit_results"></tbody>
        </table>
    </div>

    <pre id="orphanaudit_log"
         class="bg-dark text-light p-3 rounded"
         style="height: 200px; overflow-y: scroll; white-space: pre-wrap; word-break: break-all;"></pre>
@endsection

@include('common.general.inline', ['path' => 'admin/tools/database/orphanaudit', 'options' => [
    'batchUrl'                => route('admin.tools.database.orphanaudit.batch'),
    'relations'               => $relations,
    'includeCombatLogSelector' => '#orphanaudit_include_combatlog',
    'resultsSelector'         => '#orphanaudit_results',
    'progressBarSelector'     => '#orphanaudit_progress_bar',
    'progressLabelSelector'   => '#orphanaudit_progress_label',
    'logSelector'             => '#orphanaudit_log',
    'startBtnSelector'        => '#orphanaudit_start_btn',
    'pauseBtnSelector'        => '#orphanaudit_pause_btn',
    'resumeBtnSelector'       => '#orphanaudit_resume_btn',
    'stopBtnSelector'         => '#orphanaudit_stop_btn',
    'downloadBtnSelector'     => '#orphanaudit_download_btn',
    'timerSelector'           => '#orphanaudit_timer',
    'remainingCountSelector'  => '#orphanaudit_remaining_count',
]])
