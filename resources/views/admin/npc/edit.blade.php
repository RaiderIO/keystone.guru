<?php

use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcAggressiveness;
use App\Models\Npc\NpcClass;
use App\Models\Npc\NpcType;
use App\Models\Spell\Spell;
use Illuminate\Support\Collection;

/**
 * @var Npc                  $npc
 * @var Floor                $floor
 * @var array<string, mixed> $classifications
 * @var Spell[]              $spells
 * @var array<int, int>      $bolsteringNpcs
 * @var Collection<int, GameVersion> $allGameVersions
 */

$gameVersionsSelect = $allGameVersions
    ->mapWithKeys(static fn(GameVersion $gameVersion) => [$gameVersion->id => __($gameVersion->name)]);
?>

@extends('layouts.sitepage', [
    'breadcrumbsParams' => [$npc ?? null],
    'showAds' => false,
    'title' => isset($npc) ? __('view_admin.npc.edit.title_edit', ['name' => __($npc->name)]) : __('view_admin.npc.edit.title_new'),
])

@section('header-title')
    {{ isset($npc) ? __('view_admin.npc.edit.header_edit', ['name' => __($npc->name)]) : __('view_admin.npc.edit.header_new') }}
@endsection
@section('content')
    @isset($npc)
        {{ html()->modelForm($npc, 'PATCH', route('admin.npc.update', $npc->id))->attribute('autocomplete', 'off')->acceptsFiles()->open() }}
    @else
        {{ html()->form('POST', route('admin.npc.savenew'))->attribute('autocomplete', 'off')->acceptsFiles()->open() }}
    @endisset

    <div class="mb-3{{ $errors->has('name') ? ' has-error' : '' }}">
        {{ html()->label(__('view_admin.npc.edit.name'), 'name') }}
        <span class="form-required">*</span>
        {{ html()->text('name')->class('form-control') }}
        @include('common.forms.form-error', ['key' => 'name'])
    </div>

    <div class="mb-3{{ $errors->has('id') ? ' has-error' : '' }}">
        {{ html()->label(__('view_admin.npc.edit.game_id'), 'id') }}
        <span class="form-required">*</span>
        {{ html()->text('id')->class('form-control') }}
        @include('common.forms.form-error', ['key' => 'id'])
    </div>

    <div class="mb-3{{ $errors->has('game_version_id') ? ' has-error' : '' }}">
        {{ html()->label(__('view_admin.npc.edit.game_version_id'), 'game_version_id') }}
        <span class="form-required">*</span>
        {{ html()->select('game_version_id', $gameVersionsSelect, $npc->game_version_id ?? GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL])->class('form-control selectpicker') }}
        @include('common.forms.form-error', ['key' => 'game_version_id'])
    </div>

    @include('common.dungeon.select', [
        'name' => 'dungeon_ids[]',
        'selected' => isset($npc) ? $npc->dungeons->pluck('id')->toArray() : [],
        'multiple' => true,
        'showAll' => false,
        'activeOnly' => false,
        'ignoreGameVersion' => true
    ])
    @include('common.forms.form-error', ['key' => 'dungeon_ids'])

    <div class="mb-3{{ $errors->has('classification_id') ? ' has-error' : '' }}">
        {{ html()->label(__('view_admin.npc.edit.classification'), 'classification_id') }}
        <span class="form-required">*</span>
        {{ html()->select('classification_id', $classifications)->class('form-control selectpicker') }}
        @include('common.forms.form-error', ['key' => 'classification_id'])
    </div>

    <div class="mb-3{{ $errors->has('aggressiveness') ? ' has-error' : '' }}">
        {{ html()->label(__('view_admin.npc.edit.aggressiveness'), 'aggressiveness') }}
        <span class="form-required">*</span>
        <?php
        $aggressivenessSelect = [];
        foreach (NpcAggressiveness::cases() as $aggressiveness) {
            $aggressivenessSelect[$aggressiveness->value] = __(sprintf('npcaggressiveness.%s', $aggressiveness->value));
        }
        ?>
        {{ html()->select('aggressiveness', $aggressivenessSelect)->class('form-control selectpicker') }}
        @include('common.forms.form-error', ['key' => 'aggressiveness'])
    </div>

    <div class="mb-3{{ $errors->has('npc_type_id') ? ' has-error' : '' }}">
        {{ html()->label(__('view_admin.npc.edit.type'), 'npc_class_id') }}
        <span class="form-required">*</span>
        {{ html()->select('npc_type_id', NpcType::pluck('type', 'id'))->class('form-control selectpicker') }}
        @include('common.forms.form-error', ['key' => 'npc_type_id'])
    </div>

    <div class="mb-3{{ $errors->has('npc_class_id') ? ' has-error' : '' }}">
        {{ html()->label(__('view_admin.npc.edit.class'), 'npc_class_id') }}
        <span class="form-required">*</span>
        {{ html()->select('npc_class_id', NpcClass::pluck('name', 'id')->mapWithKeys(static fn($name, $id) => [$id => __($name)]))->class('form-control selectpicker') }}
        @include('common.forms.form-error', ['key' => 'npc_class_id'])
    </div>

    <div class="mb-3{{ $errors->has('level') ? ' has-error' : '' }}">
        {{ html()->label(__('view_admin.npc.edit.level'), 'level') }}
        {{ html()->number('level', $npc->level ?? null)->class('form-control') }}
        @include('common.forms.form-error', ['key' => 'level'])
    </div>

    <div class="mb-3">
        <div class="row">
            <div class="col">
                <div class="{{ $errors->has('dangerous') ? ' has-error' : '' }}">
                    <div class="form-check">
                        {{ html()->checkbox('dangerous', isset($npc) ? $npc->dangerous : 0, 1)->class('form-check-input') }}
                        {{ html()->label(__('view_admin.npc.edit.dangerous'), 'dangerous')->class('form-check-label') }}
                    </div>
                    @include('common.forms.form-error', ['key' => 'dangerous'])
                </div>
            </div>
            <div class="col">
                <div class="{{ $errors->has('truesight') ? ' has-error' : '' }}">
                    <div class="form-check">
                        {{ html()->checkbox('truesight', isset($npc) ? $npc->truesight : 0, 1)->class('form-check-input') }}
                        {{ html()->label(__('view_admin.npc.edit.truesight'), 'truesight')->class('form-check-label') }}
                    </div>
                    @include('common.forms.form-error', ['key' => 'truesight'])
                </div>
            </div>
            <div class="col">
                <div class="{{ $errors->has('bursting') ? ' has-error' : '' }}">
                    <div class="form-check">
                        {{ html()->checkbox('bursting', isset($npc) ? $npc->bursting : 1, 1)->class('form-check-input') }}
                        {{ html()->label(__('view_admin.npc.edit.bursting'), 'bursting')->class('form-check-label') }}
                    </div>
                    @include('common.forms.form-error', ['key' => 'bursting'])
                </div>
            </div>
            <div class="col">
                <div class="{{ $errors->has('bolstering') ? ' has-error' : '' }}">
                    <div class="form-check">
                        {{ html()->checkbox('bolstering', isset($npc) ? $npc->bolstering : 1, 1)->class('form-check-input') }}
                        {{ html()->label(__('view_admin.npc.edit.bolstering'), 'bolstering')->class('form-check-label') }}
                    </div>
                    @include('common.forms.form-error', ['key' => 'bolstering'])
                </div>
            </div>
            <div class="col">
                <div class="{{ $errors->has('sanguine') ? ' has-error' : '' }}">
                    <div class="form-check">
                        {{ html()->checkbox('sanguine', isset($npc) ? $npc->sanguine : 1, 1)->class('form-check-input') }}
                        {{ html()->label(__('view_admin.npc.edit.sanguine'), 'sanguine')->class('form-check-label') }}
                    </div>
                    @include('common.forms.form-error', ['key' => 'sanguine'])
                </div>
            </div>
            <div class="col">
                <div class="{{ $errors->has('runs_away_in_fear') ? ' has-error' : '' }}">
                    <div class="form-check">
                        {{ html()->checkbox('runs_away_in_fear', isset($npc) ? $npc->runs_away_in_fear : 0, 1)->class('form-check-input') }}
                        {{ html()->label(__('view_admin.npc.edit.runs_away_in_fear'), 'runs_away_in_fear')->class('form-check-label') }}
                    </div>
                    @include('common.forms.form-error', ['key' => 'runs_away_in_fear'])
                </div>
            </div>
        </div>
    </div>

    <div class="mb-3">
        {{ html()->label(__('view_admin.npc.edit.bolstering_npc_whitelist'), 'bolstering_whitelist_npcs[]') }}
        {{ html()->multiselect('bolstering_whitelist_npcs[]', $bolsteringNpcs, isset($npc) ? $npc->npcBolsteringWhitelists->pluck(['whitelist_npc_id'])->toArray() : [])->class('form-control selectpicker')->data('live-search', 'true')->data('selected-text-format', 'count > 1')->data('count-selected-text', __('view_admin.npc.edit.bolstering_npc_whitelist_count')) }}
    </div>

    <div class="mb-3">
        {{ html()->label(__('view_admin.npc.edit.spells'), 'spells[]') }}
        @php($selectedSpells = isset($npc) ? $npc->spells(false)->get()->pluck(['id'])->toArray() : [])
        {{-- Lets the save tell a deselected spell from one that a combat log added after this page was opened --}}
        <input type="hidden" name="original_spells" value="{{ implode(',', $selectedSpells) }}">
        <!--suppress HtmlFormInputWithoutLabel -->
        <select class="form-select selectpicker" name="spells[]" multiple="multiple"
                data-live-search="true" data-selected-text-format="count > 1"
                data-count-selected-text="{{ __('view_admin.npc.edit.spells_count') }}">
            @foreach($spells as $spell)
                {{-- data-content is parsed as HTML by the select renderer, so its values are escaped for the markup and again for the attribute --}}
                <option value="{{$spell->id}}" {{in_array($spell->id, $selectedSpells) ? 'selected="selected"' : ''}}
                data-content="<span><img src='{{ e($spell->icon_url) }}' width='24px'/> {{ e(__($spell->name)) }} ({{$spell->id}}) </span>"
                >{{ __($spell->name) }} ({{ $spell->id }})</option>
            @endforeach
        </select>
    </div>



    <div class="mb-3">
        {{ html()->input('submit')->value(__('view_admin.npc.edit.submit'))->class('btn btn-info')->name('submit') }}
        @isset($npc)
            <div class="float-end">
                {{ html()->input('submit')->value(__('view_admin.npc.edit.save_as_new_npc'))->class('btn btn-info')->name('submit') }}
            </div>
        @endisset
    </div>

    {{ html()->closeModelForm() }}

    @isset($npc)
        <div class="mb-3">
            @include('admin.npc.npchealth', ['npc' => $npc])
        </div>

        <div class="mb-3">
            @include('admin.npc.npcenemyforces', ['npc' => $npc])
        </div>
    @endisset
@endsection
