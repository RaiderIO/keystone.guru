<?php

use App\Logic\Spell\DuplicateSpells\DuplicateSpellGroup;
use App\Logic\Spell\DuplicateSpells\MissingSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCounter;
use App\Models\Spell\SpellMissType;
use App\Models\Spell\SpellSchool;
use Illuminate\Support\Collection;

/**
 * @var Collection<int, DuplicateSpellGroup> $candidates
 * @var Collection<int, string>              $npcNamesById
 * @var Collection<int, MissingSpell>        $missing
 * @var int                                  $numToHide
 */
?>
@extends('layouts.sitepage', ['showAds' => false, 'title' => __('view_admin.tools.npc.duplicatespells.title')])

@section('header-title', __('view_admin.tools.npc.duplicatespells.header'))

@section('scripts')
    @parent

    <script type="text/javascript">
        $(function () {
            $('.missing_spell_show').on('click', function () {
                let $button = $(this).prop('disabled', true);
                $.ajax({
                    type: 'PUT',
                    url: `/ajax/admin/spell/${$button.data('id')}`,
                    data: {
                        hidden_on_map: 0
                    },
                    dataType: 'json'
                }).done(function () {
                    showSuccessNotification(lang.get('js.toggle_spell_visibility_success'));
                    $button.closest('li').remove();
                }).fail(function () {
                    showErrorNotification(lang.get('js.toggle_spell_visibility_error'));
                    $button.prop('disabled', false);
                });
            });

            $('.duplicate_spell_group').on('change', '.duplicate_spell', function () {
                let $group = $(this).closest('.duplicate_spell_group');
                $group.find('.duplicate_spell_save').prop('disabled', $group.find('.duplicate_spell:checked').length === 0);
            }).on('click', '.duplicate_spell_save', function () {
                let $button = $(this).prop('disabled', true);
                let $group = $button.closest('.duplicate_spell_group');
                let getIds = (selector) => $group.find(selector).map((index, element) => $(element).data('id')).get();

                $.ajax({
                    type: 'PUT',
                    url: '/ajax/admin/duplicate-spells',
                    data: {
                        shown: getIds('.duplicate_spell:checked'),
                        hidden: getIds('.duplicate_spell:not(:checked)')
                    }
                }).done(function () {
                    showSuccessNotification(lang.get('js.toggle_spell_visibility_success'));
                    $group.remove();
                }).fail(function (xhr) {
                    showErrorNotification(xhr.responseJSON?.errors?.hidden?.[0] ?? lang.get('js.toggle_spell_visibility_error'));
                    $button.prop('disabled', false);
                });
            });
        });
    </script>
@endsection

@section('content')
    @if($numToHide > 0)
        <div class="alert alert-info">
            {{ trans_choice('view_admin.tools.npc.duplicatespells.num_to_hide', $numToHide, ['count' => $numToHide]) }}
        </div>
    @endif

    @if($missing->isNotEmpty())
        <h4>{{ __('view_admin.tools.npc.duplicatespells.missing_header') }}</h4>
        <p>{{ __('view_admin.tools.npc.duplicatespells.missing_description') }}</p>
        <ul class="list-unstyled mb-4">
            @foreach($missing as $missingSpell)
                <li class="mb-2">
                    <button type="button" class="btn btn-success btn-sm me-2 missing_spell_show" data-id="{{ $missingSpell->spell->id }}">
                        {{ __('view_admin.tools.npc.duplicatespells.show_again') }}
                    </button>
                    {{ $missingSpell->spell->getTranslatedName() }} ({{ $missingSpell->spell->id }}):
                    @foreach($missingSpell->npcIds as $npcId)
                        {{ __($npcNamesById->get($npcId, '')) }} ({{ $npcId }}){{ $loop->last ? '' : ',' }}
                    @endforeach
                </li>
            @endforeach
        </ul>
    @endif

    @if($candidates->isEmpty())
        <p>{{ __('view_admin.tools.npc.duplicatespells.none') }}</p>
    @else
        <p>{{ __('view_admin.tools.npc.duplicatespells.description') }}</p>
    @endif

    @foreach($candidates as $group)
        <div class="duplicate_spell_group mb-4">
            <h4>{{ $group->name }}</h4>
            @include('admin.tools.npc.duplicatespellsuggestion', ['group' => $group])
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead>
                    <tr>
                        <th>{{ __('view_admin.tools.npc.duplicatespells.spell') }}</th>
                        <th>{{ __('view_admin.tools.npc.duplicatespells.spell_description') }}</th>
                        <th>{{ __('view_admin.tools.npc.duplicatespells.school') }}</th>
                        <th>{{ __('view_admin.tools.npc.duplicatespells.miss_types') }}</th>
                        <th>{{ __('view_admin.tools.npc.duplicatespells.counters') }}</th>
                        <th>{{ __('view_admin.tools.npc.duplicatespells.dispel_type') }}</th>
                        <th>{{ __('view_admin.tools.npc.duplicatespells.mechanic') }}</th>
                        <th>{{ __('view_admin.tools.npc.duplicatespells.cast_time') }}</th>
                        <th>{{ __('view_admin.tools.npc.duplicatespells.duration') }}</th>
                        <th>{{ __('view_admin.tools.npc.duplicatespells.npcs') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($group->undecidedSpells as $spell)
                            <?php /** @var Spell $spell */ ?>
                        <tr>
                            <td class="text-nowrap">
                                <input type="checkbox" class="form-check-input duplicate_spell me-2" checked
                                       id="duplicate_spell_{{ $spell->id }}" data-id="{{ $spell->id }}"
                                       @disabled(isset($group->lastOfNpcIds[$spell->id]))>
                                <label for="duplicate_spell_{{ $spell->id }}">{{ $spell->id }}</label>
                                <a href="{{ Spell::getWowheadLink($spell->game_version_id, $spell->id, $group->name) }}"
                                   target="_blank" rel="noopener">{{ $group->name }}</a>
                                @isset($group->lastOfNpcIds[$spell->id])
                                    <small class="text-muted d-block text-wrap">
                                        {{ trans_choice('view_admin.tools.npc.duplicatespells.last_of_npc', count($group->lastOfNpcIds[$spell->id]), [
                                            'npcs' => collect($group->lastOfNpcIds[$spell->id])->map(fn(int $npcId): string => __($npcNamesById->get($npcId, $npcId)))->implode(', '),
                                        ]) }}
                                    </small>
                                @endisset
                            </td>
                            <td style="min-width: 14rem">{{ $spell->description }}</td>
                            <td>{{ SpellSchool::maskToTranslatedString($spell->schools_mask) }}</td>
                            <td>{{ SpellMissType::maskToTranslatedString($spell->miss_types_mask) }}</td>
                            <td>{{ SpellCounter::maskToTranslatedString($spell->counters_mask) }}</td>
                            <td>{{ __($spell->dispel_type) }}</td>
                            <td>{{ __($spell->mechanic) }}</td>
                            <td>{{ $spell->cast_time > 0 ? sprintf('%ss', $spell->cast_time / 1000) : '-' }}</td>
                            <td>{{ $spell->duration > 0 ? sprintf('%ss', $spell->duration / 1000) : '-' }}</td>
                            <td>
                                @foreach($group->npcIdsBySpellId[$spell->id] as $npcId)
                                    {{ __($npcNamesById->get($npcId, '')) }} ({{ $npcId }}){{ $loop->last ? '' : ',' }}
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <button type="button" class="btn btn-success btn-sm duplicate_spell_save">
                {{ __('view_admin.tools.npc.duplicatespells.save') }}
            </button>
        </div>
    @endforeach
@endsection
