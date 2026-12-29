<?php

use App\Models\Dungeon;
use App\Models\Npc\NpcClassification;
use Illuminate\Support\Collection;

/**
 * @var Dungeon                  $contextDungeon
 * @var Collection<int, Dungeon> $gameVersionDungeons
 * @var Collection<int, string>  $dungeonSlugsById
 */
?>
@extends('layouts.sitepage', [
    'title' => __('view_compendium.spell.index.title'),
    'dungeonContextLinks' => $gameVersionDungeons->mapWithKeys(fn (Dungeon $dungeon) => [
        $dungeon->key => route('spell.compendium.index.dungeon', ['dungeon' => $dungeon])
    ]),
])

@section('header-title')
    {{ __('view_compendium.spell.index.header') }}
@endsection

@section('lang-names', true)

@section('scripts')
    @parent

    <script type="text/javascript">
        $(function () {
            const assetsBaseUrl = '{{ config('keystoneguru.assets_base_url') }}';
            const bossClassificationIds = @json([
                    NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_BOSS],
                    NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_FINAL_BOSS]
                ]);

            const skullIconUrl = '{{ ksgAssetImage('mapicon/raid_marker_skull.png') }}';
            const spellShowBaseUrl = '{{ route('spell.compendium.index') }}';
            const npcShowBaseUrl = '{{ route('npc.compendium.index') }}';
            const spellTemplate = Handlebars.templates['spell_template'];
            const npcTemplate = Handlebars.templates['npc'];
            // The dungeon in the URL is what this page is about; the filter below is only a way to
            // navigate to another dungeon's page. Reading the table's dungeon off the select instead
            // would list a different dungeon whenever the select does not offer this one - it only
            // lists dungeons mapped for the visitor's game version, which the URL is not bound by.
            const contextDungeonId = {{ $contextDungeon->id }};

            const table = $('#compendium_spell_table').DataTable({
                'processing': true,
                'serverSide': true,
                'responsive': true,
                'searching': true,
                'ajax': {
                    'url': '{{ route('ajax.spell.compendium.search') }}',
                    'data': function (d) {
                        d.dungeon_id = contextDungeonId;
                    },
                },
                'lengthMenu': [25],
                'bLengthChange': false,
                'order': [[0, 'asc']],
                'columns': [
                    {
                        'title': '{{ __('view_compendium.spell.index.table_header_name') }}',
                        'data': 'name',
                        'name': 'name',
                        'render': function (data, type, row) {
                            return spellTemplate({
                                compendium_url: `${spellShowBaseUrl}/${row.id}-${slugify(data ?? '')}`,
                                wowhead_tooltip_data: row.wowhead_tooltip_data,
                                spell_tooltip: row.tooltip_data ? JSON.stringify(row.tooltip_data) : null,
                                icon_url: row.icon_url,
                                name: data ?? '',
                            });
                        },
                    },
                    {
                        'title': '{{ __('view_compendium.spell.index.table_header_dungeons') }}',
                        'data': 'dungeon_names',
                        'name': 'dungeon_id',
                        'searchable': false,
                    },
                    {
                        'title': '{{ __('view_compendium.spell.index.table_header_used_by') }}',
                        'data': 'npcs',
                        'name': 'npcs',
                        'orderable': false,
                        'searchable': false,
                        'render': function (data) {
                            if (!data || !data.length) {
                                return '';
                            }

                            return data.map(function (npc) {
                                return npcTemplate($.extend({}, getHandlebarsDefaultVariables(), {
                                    compendium_url: `${npcShowBaseUrl}/${npc.id}-${slugify(lang.get(npc.name))}`,
                                    portrait_url: `${assetsBaseUrl}/${npc.enemy_portrait_url}`,
                                    is_boss: bossClassificationIds.includes(npc.classification_id),
                                    boss_icon_url: skullIconUrl,
                                    name: lang.get(npc.name),
                                    npc_tooltip: npc.tooltip_data ? JSON.stringify(npc.tooltip_data) : null,
                                }));
                            }).join('');
                        },
                    },
                ],
                'createdRow': function (row, data) {
                    $(row).css('cursor', 'pointer').on('click', function (e) {
                        if (!$(e.target).closest('a').length) {
                            window.location.href = `${spellShowBaseUrl}/${data.id}-${slugify(data.name)}`;
                        }
                    });
                },
                'drawCallback': function () {
                    if (typeof $WowheadPower !== 'undefined') {
                        $WowheadPower.refreshLinks();
                    }
                },
                'language': $.extend({}, lang.messages[`${lang.locale}.datatables`], {
                    'emptyTable': lang.get('js.datatable_no_spells_in_table'),
                }),
            });

            // Picking another dungeon navigates to that dungeon's page - that keeps the URL, the
            // header's dungeon selection and the dungeon context in sync. Should the selection ever
            // hold something that is not a dungeon id (the select can emit season/expansion
            // options), fall back to just reloading the table.
            const dungeonSlugsById = @json($dungeonSlugsById);
            const dungeonBaseUrl = '{{ route('compendium.index') }}/dungeon';

            $('#compendium_filter_dungeon').on('change', function () {
                const dungeonSlug = dungeonSlugsById[$(this).val()];

                if (dungeonSlug) {
                    window.location.href = `${dungeonBaseUrl}/${dungeonSlug}/spell`;
                } else {
                    table.ajax.reload();
                }
            });
        });
    </script>
@endsection

@section('content')
    @include('dungeonroute.discover.wallpaper', ['dungeon' => $contextDungeon])

    <div class="compendium_toolbar">
        <div class="compendium_toolbar_filter">
            @include('common.dungeon.select', [
                'id'          => 'compendium_filter_dungeon',
                'label'       => false,
                'showAll'     => false,
                'showSeasons' => true,
                'required'    => false,
                'selected'    => $contextDungeon->id,
            ])
        </div>
    </div>

    <div class="compendium_datatable">
        <table id="compendium_spell_table" class="tablesorter default_table compendium_table">
            <thead>
            <tr>
                <th width="25%">{{ __('view_compendium.spell.index.table_header_name') }}</th>
                <th width="25%">{{ __('view_compendium.spell.index.table_header_dungeons') }}</th>
                <th width="50%">{{ __('view_compendium.spell.index.table_header_used_by') }}</th>
            </tr>
            </thead>
        </table>
    </div>
@endsection
