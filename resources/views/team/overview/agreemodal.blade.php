<?php

use App\Models\Season;

/**
 * Filled in by the script for the route it is opened for.
 *
 * @var Season $season
 */
$levels = range($season->key_level_min, $season->key_level_max);
?>
@component('common.general.modal', ['id' => 'team_agree_modal', 'labelledBy' => 'team_agree_modal_title', 'keyboard' => true])
    <form class="team_agree_form">
        <h2 id="team_agree_modal_title" class="h4"></h2>
        <p class="team_agree_route"></p>

        <fieldset class="team_agree_scope mb-3">
            <legend class="fs-6 mb-1">{{ __('view_team.overview.agree.scope') }}</legend>
            <div class="form-check">
                <input type="radio" class="form-check-input" name="team_agree_scope" id="team_agree_scope_lineup" value="lineup">
                <label class="form-check-label team_agree_lineup_name" for="team_agree_scope_lineup"></label>
            </div>
            <div class="form-check">
                <input type="radio" class="form-check-input" name="team_agree_scope" id="team_agree_scope_team" value="team">
                <label class="form-check-label" for="team_agree_scope_team">{{ __('view_team.overview.agree.scope_team') }}</label>
            </div>
        </fieldset>

        <div class="team_agree_levels mb-3">
            @foreach(['level_min' => 'level_from', 'level_max' => 'level_to'] as $name => $label)
                <div>
                    <label for="team_agree_{{ $name }}" class="form-label mb-1">{{ __(sprintf('view_team.overview.agree.%s', $label)) }}</label>
                    <select id="team_agree_{{ $name }}" name="{{ $name }}" class="form-select">
                        @foreach($levels as $level)
                            <option value="{{ $level }}">+{{ $level }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
        </div>

        <ul class="team_agree_impact" role="status"></ul>

        <div class="alert alert-danger team_agree_error" role="alert" hidden>
            <span class="team_agree_error_text"></span>
            <button type="button" class="btn btn-secondary btn-sm team_agree_reload">{{ __('view_team.overview.agree.reload') }}</button>
        </div>

        <div class="team_agree_actions">
            <button type="submit" class="btn btn-accent team_agree_save"></button>
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('view_team.overview.agree.cancel') }}</button>
            <button type="button" class="btn btn-link team_agree_remove">{{ __('view_team.overview.agree.remove') }}</button>
        </div>
    </form>
@endcomponent
