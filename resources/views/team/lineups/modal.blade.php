<?php

use App\Models\Team\TeamLineup;
use App\Models\Team\TeamLineupSlot;

/**
 * Creates a lineup or changes one. Filled in by the script, which also adds the options of the slots.
 */
$slotPositions = range(TeamLineupSlot::POSITION_TANK, TeamLineupSlot::POSITION_LAST);
?>
@component('common.general.modal', ['id' => 'team_lineup_modal', 'labelledBy' => 'team_lineup_modal_title', 'keyboard' => true, 'static' => true])
    <form class="team_lineup_form" novalidate>
        <h2 id="team_lineup_modal_title" class="h4"></h2>

        @foreach($slotPositions as $position)
            <?php $isTank = $position === TeamLineupSlot::POSITION_TANK; ?>
            @if($position === TeamLineupSlot::POSITION_TANK + 1)
                <button type="button" class="btn btn-link team_lineup_party_toggle" aria-expanded="false" aria-controls="team_lineup_party">
                    <i class="fas fa-chevron-right" aria-hidden="true"></i> {{ __('view_team.lineups.add_party') }}
                </button>
                <div id="team_lineup_party" hidden>
            @endif
            <fieldset class="team_lineup_slot" data-position="{{ $position }}">
                <legend>{{ $isTank ? __('view_team.lineups.tank') : __('view_team.lineups.party_member', ['number' => $position]) }}</legend>
                {{-- Above the fields: the list that opens on focus would cover it below them --}}
                <p id="team_lineup_error_{{ $position }}" class="team_lineup_slot_error" role="alert" hidden></p>
                <div class="team_lineup_slot_fields">
                    @foreach(['class', 'specialization', 'member'] as $field)
                        <?php $id = sprintf('team_lineup_%s_%d', $field, $position); ?>
                        <div>
                            <label for="{{ $id }}" class="visually-hidden">{{ __(sprintf('view_team.lineups.%s', $field)) }}</label>
                            <select id="{{ $id }}" class="form-control selectpicker" data-field="{{ $field }}"
                                    data-live-search="{{ $field === 'class' ? 'false' : 'true' }}"></select>
                        </div>
                    @endforeach
                </div>
            </fieldset>
            @if($position === TeamLineupSlot::POSITION_LAST)
                </div>
            @endif
        @endforeach

        <div class="team_lineup_name">
            <label for="team_lineup_name" class="form-label mb-1">{{ __('view_team.lineups.name') }}</label>
            <input type="text" id="team_lineup_name" name="name" class="form-control" maxlength="{{ TeamLineup::NAME_MAX_LENGTH }}" autocomplete="off">
        </div>

        <div class="team_lineup_routes" hidden>
            <label for="team_lineup_routes_from" class="form-label mb-1">{{ __('view_team.lineups.routes_from') }}</label>
            <select id="team_lineup_routes_from" name="routes_from_lineup_id" class="form-select" aria-describedby="team_lineup_routes_hint"></select>
            <p id="team_lineup_routes_hint" class="form-text mb-0">{{ __('view_team.lineups.routes_from_hint') }}</p>
        </div>

        <div class="alert alert-danger team_lineup_error" role="alert" hidden></div>

        <div class="team_lineup_actions">
            <button type="submit" class="btn btn-accent team_lineup_save"></button>
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('view_team.lineups.cancel') }}</button>
        </div>
    </form>
@endcomponent
