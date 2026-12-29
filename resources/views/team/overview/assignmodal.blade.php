<?php

use App\Models\Season;

/**
 * Filled in by the script for the route it is opened for.
 *
 * @var Season $season
 */
$levels = range($season->key_level_min, $season->key_level_max);
?>
@component('common.general.modal', ['id' => 'team_assign_modal', 'labelledBy' => 'team_assign_modal_title', 'keyboard' => true])
    <form class="team_assign_form">
        <h2 id="team_assign_modal_title" class="h4"></h2>
        <p class="team_assign_route"></p>

        <fieldset class="team_assign_scope mb-3">
            <legend class="fs-6 mb-1">{{ __('view_team.overview.assign.scope') }}</legend>
            <div class="form-check">
                <input type="radio" class="form-check-input" name="team_assign_scope" id="team_assign_scope_lineup" value="lineup">
                <label class="form-check-label team_assign_lineup_name" for="team_assign_scope_lineup"></label>
            </div>
            <div class="form-check">
                <input type="radio" class="form-check-input" name="team_assign_scope" id="team_assign_scope_team" value="team">
                <label class="form-check-label" for="team_assign_scope_team">{{ __('view_team.overview.assign.scope_team') }}</label>
            </div>
        </fieldset>

        <div class="team_assign_levels mb-3">
            @foreach(['level_min' => 'level_from', 'level_max' => 'level_to'] as $name => $label)
                <div>
                    <label for="team_assign_{{ $name }}" class="form-label mb-1">{{ __(sprintf('view_team.overview.assign.%s', $label)) }}</label>
                    <select id="team_assign_{{ $name }}" name="{{ $name }}" class="form-select">
                        @foreach($levels as $level)
                            <option value="{{ $level }}">+{{ $level }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
        </div>

        <ul class="team_assign_impact" role="status"></ul>

        <div class="alert alert-danger team_assign_error" role="alert" hidden>
            <span class="team_assign_error_text"></span>
            <button type="button" class="btn btn-secondary btn-sm team_assign_reload">{{ __('view_team.overview.assign.reload') }}</button>
        </div>

        <div class="team_assign_actions">
            <button type="submit" class="btn btn-accent team_assign_save"></button>
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('view_team.overview.assign.cancel') }}</button>
            <button type="button" class="btn btn-link team_assign_remove">{{ __('view_team.overview.assign.remove') }}</button>
        </div>
    </form>
@endcomponent
