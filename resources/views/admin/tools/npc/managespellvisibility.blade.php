<?php

use App\Models\Dungeon;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use Illuminate\Support\Collection;

/**
 * @var Collection<int, Npc>   $npcs
 * @var Collection<int, Spell> $spells
 * @var Dungeon|null           $dungeon
 */
?>
@extends('layouts.sitepage', ['showAds' => false, 'title' => __('view_admin.tools.npc.managespellvisibility.title')])

@section('header-title', __('view_admin.tools.npc.managespellvisibility.header'))

@section('scripts')
    @parent

    <script type="text/javascript">
        $(function () {

            // All input fields that are checkboxes with spell class
            $('.spell').bind('change', function () {
                let hiddenOnMap = $(this).is(':checked');
                let spellId = $(this).data('id');
                $.ajax({
                    type: 'PUT',
                    url: `/ajax/admin/spell/${spellId}`,
                    data: {
                        hidden_on_map: hiddenOnMap ? 0 : 1
                    },
                    dataType: 'json',
                    success: function () {
                        showSuccessNotification(lang.get('js.toggle_spell_visibility_success'));

                        $(`.spell-${spellId}`).prop('checked', hiddenOnMap);
                    },
                    error: function () {
                        showErrorNotification(lang.get('js.toggle_spell_visibility_error'));
                    }
                });
            });

            $('.npc_spell').bind('change', function () {
                let $checkbox = $(this);
                let shownForNpc = $checkbox.is(':checked');
                $.ajax({
                    type: 'PUT',
                    url: `/ajax/admin/npcspell/${$checkbox.data('id')}/visibility`,
                    data: {
                        hidden_for_npc: shownForNpc ? 0 : 1
                    },
                    success: function () {
                        showSuccessNotification(lang.get('js.toggle_npc_spell_visibility_success'));

                        $checkbox.closest('.row').find('.npc_spell_manually_set').removeClass('d-none');
                    },
                    error: function () {
                        showErrorNotification(lang.get('js.toggle_npc_spell_visibility_error'));

                        $checkbox.prop('checked', !shownForNpc);
                    }
                });
            });
        });
    </script>
@endsection

@section('content')

    {{ html()->form('POST', route('admin.tools.npc.managespellvisibility.submit', ))->open() }}
    @include('common.dungeon.select', [
        'id' => 'spell_visibility_dungeon_select',
        'activeOnly' => false,
        'ignoreGameVersion' => true,
        'selected' => isset($dungeon) ? $dungeon?->id : null,
    ])

    <div class="mb-3">
        <button type="submit" class="btn btn-success">
            {{ __('view_admin.tools.npc.managespellvisibility.submit') }}
        </button>
    </div>

    {{ html()->form()->close() }}

    {{ $npcs->links() }}

    @foreach($npcs as $npc)
        <div class="mb-3">
            <h4>
                {{ __($npc->name) }} ({{ __($npc->id) }})
            </h4>
            <div class="row fw-bold">
                <div class="col-1">
                    {{ __('view_admin.tools.npc.managespellvisibility.header_all_npcs') }}
                    <i class="fas fa-info-circle" data-bs-toggle="tooltip"
                       title="{{ __('view_admin.tools.npc.managespellvisibility.header_all_npcs_tooltip') }}"></i>
                </div>
                <div class="col-1">
                    {{ __('view_admin.tools.npc.managespellvisibility.header_this_npc') }}
                    <i class="fas fa-info-circle" data-bs-toggle="tooltip"
                       title="{{ __('view_admin.tools.npc.managespellvisibility.header_this_npc_tooltip') }}"></i>
                </div>
                <div class="col">
                    {{ __('view_admin.tools.npc.managespellvisibility.header_spell') }}
                </div>
            </div>
            <?php
                $sortedNpcSpells = $npc->npcSpells->sortBy(function(NpcSpell $npcSpell) use($spells) {
                    /** @var Spell|null $spell */
                    $spell = $spells->get($npcSpell->spell_id);
                    return $spell === null ? (string)$npcSpell->spell_id : __($spell->name);
                })->values();
                ?>
            @foreach($sortedNpcSpells as $npcSpell)
                    <?php
                    /** @var Spell $spell */
                    $spell = $spells->get($npcSpell->spell_id);
                    ?>
                <div class="row">
                    @if($spell === null)
                        <div class="col">
                            <div class="form-element">
                                {{ __('view_admin.tools.npc.managespellvisibility.spell_not_found') }}
                                ({{ $npcSpell->spell_id }})
                            </div>
                        </div>
                    @else
                        <div class="col-1">
                            <div class="form-check">
                                <input type="checkbox"
                                       class="form-check-input spell spell-{{ $npcSpell->spell_id }}"
                                       name="spell-{{ $npcSpell->spell_id }}"
                                       data-id="{{ $npcSpell->spell_id }}"
                                       value="{{ $npcSpell->spell_id }}" {{ $spell->hidden_on_map ? '' : 'checked' }}>
                            </div>
                        </div>
                        <div class="col-1">
                            <div class="form-check">
                                <input type="checkbox"
                                       class="form-check-input npc_spell"
                                       name="npc_spell-{{ $npcSpell->id }}"
                                       data-id="{{ $npcSpell->id }}"
                                       value="{{ $npcSpell->id }}" {{ $npcSpell->hidden_for_npc ? '' : 'checked' }}>
                            </div>
                        </div>
                        <div class="col">
                            <div class="form-element" style="line-height: 2.5">
                                <a class="spell_wowhead_url-{{ $spell->id }}"
                                   href="{{ Spell::getWowheadLink($spell->game_version_id, $spell->id, __($spell->name, [], 'en_US')) }}"
                                   data-wh-icon-size="medium"
                                >
                                    {{ __($spell->name) }}
                                </a>
                                ({{ $spell->id }})
                                <span class="badge bg-secondary npc_spell_manually_set {{ $npcSpell->hidden_manually_set_at === null ? 'd-none' : '' }}">
                                    {{ __('view_admin.tools.npc.managespellvisibility.manually_set') }}
                                </span>
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endforeach

    {{ $npcs->links() }}
@endsection
