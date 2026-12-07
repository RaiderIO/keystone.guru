<?php

use App\Logic\MDT\Exception\ImportWarning;
use App\Models\Dungeon;
use App\Models\Npc\Npc;
use Illuminate\Support\Collection;

/**
 * @var Collection<int, ImportWarning> $warnings
 */
?>
@extends('layouts.sitepage', ['showAds' => false, 'title' => __('view_admin.tools.mdt.diff.title')])

@section('header-title', __('view_admin.tools.mdt.diff.header'))

@section('scripts')
    @parent

    <!--suppress HtmlDeprecatedAttribute -->
    <script type="text/javascript">
        $(function () {
            $('.apply_btn').unbind('click').bind('click', function () {
                var $this = $(this);
                console.log($this, $this.data('id'));


                $.ajax({
                    type: 'POST',
                    url: '/ajax/tools/mdt/diff/apply',
                    dataType: 'json',
                    data: {
                        category: $this.data('category'),
                        dungeon_id: $this.data('dungeon_id'),
                        npc_id: $this.data('id'),
                        value: $this.data('new')
                    },
                    beforeSend: function () {
                        $this.addClass('btn-disabled');
                    },
                    success: function () {
                        // Remove the parent
                        $('#' + $this.data('category') + '_' + $this.data('id')).fadeOut(500);
                    },
                    complete: function () {
                        $this.removeClass('btn-disabled');
                    }
                });
            });
        });
    </script>

@endsection()

@section('content')
    <?php
    /** @var Collection<int, ImportWarning> $typedWarnings */
    $typedWarnings = $warnings;
    $warnings      = $typedWarnings->groupBy(static fn(ImportWarning $item): string => $item->getCategory());

    $headers = [
        'mismatched_health'               => __('view_admin.tools.mdt.diff.headers.mismatched_health'),
        'mismatched_enemy_count'          => __('view_admin.tools.mdt.diff.headers.mismatched_enemy_count'),
        'mismatched_enemy_type'           => __('view_admin.tools.mdt.diff.headers.mismatched_enemy_type'),
        'missing_npc'                     => __('view_admin.tools.mdt.diff.headers.missing_npc'),
        'mismatched_enemy_forces'         => __('view_admin.tools.mdt.diff.headers.mismatched_enemy_forces'),
        'mismatched_enemy_forces_teeming' => __('view_admin.tools.mdt.diff.headers.mismatched_enemy_forces_teeming'),
    ]
    ?>

    @foreach($warnings as $key => $category)
        <div class="mb-3">
            <h2 class="h1">
                {{ $headers[$key] }}
            </h2>
            <table class="w-100">
                <tr>
                    <th width="15%">{{ __('view_admin.tools.mdt.diff.table_header_dungeon') }}</th>
                    <th width="20%">{{ __('view_admin.tools.mdt.diff.table_header_npc') }}</th>
                    <th width="30%">{{ __('view_admin.tools.mdt.diff.table_header_message') }}</th>
                    <th width="15%">{{ __('view_admin.tools.mdt.diff.table_header_actions') }}</th>
                </tr>
                @foreach($category as $importWarning)
                        <?php /** @var ImportWarning $importWarning */
                        /** @var array{old: ?string, new: ?string, npc: ?Npc, mdt_npc: object} $data */
                        $data   = ($importWarning->getData());
                        $mdtNpc = $data['mdt_npc'];

                        $old         = $data['old'] ?? '';
                        $new         = $data['new'] ?? '';
                        $count       = isset($data['npc']) ? $data['npc']->enemies->count() : 0;
                        $dungeonName = isset($data['npc']) && $data['npc']->dungeons->isNotEmpty() ? $data['npc']->dungeons->first()->name : __('view_admin.tools.mdt.diff.no_dungeon_name_found');
                        ?>
                    <tr id="{{ $key . '_' . $mdtNpc->id }}">
                        <td>
                            {{ __($dungeonName) }}
                        </td>
                        <td>
                            {{
                            __('view_admin.tools.mdt.diff.npc_message', [
                                'npcName' => $mdtNpc->name ?? __('view_admin.tools.mdt.diff.no_npc_name_found'),
                                'npcId' => $mdtNpc->id,
                                'count' => $count]
                                )
                             }}
                        </td>
                        <td>
                            {{ $importWarning->getMessage() }}
                        </td>
                        <td>
                            @if( $key === 'mismatched_health' || $key === 'mismatched_enemy_forces' || $key === 'mismatched_enemy_forces_teeming' || $key === 'mismatched_enemy_type')
                                    <?php
                                    /** @var Dungeon $dungeon */
                                    $dungeon = $data['npc']?->dungeons->first();
                                    ?>
                                <button class="btn btn-primary apply_btn"
                                        data-id="{{ $mdtNpc->id }}"
                                        data-dungeon_id="{{ $dungeon->id }}"
                                        data-category="{{ $key }}"
                                        data-new="{{ $new }}">
                                    {{ __('view_admin.tools.mdt.diff.apply_mdt_kg') }}
                                </button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endforeach
@endsection
