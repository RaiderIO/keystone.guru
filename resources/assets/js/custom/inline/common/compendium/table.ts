import type {ColumnOptions} from 'datatables.net';
import {getHandlebarsDefaultVariables, slugify} from '../../../util.ts';
import {initDataTable} from '../../datatable.ts';
import {InlineCode} from '../../inlinecode.ts';

interface CompendiumNpc {
    id: number;
    name: string;
    enemy_portrait_url: string;
    classification_id: number;
    tooltip_data: object | null;
}

interface CompendiumSpell {
    id: number;
    name: string;
    icon_url: string;
    wowhead_tooltip_data: string;
    tooltip_data: object | null;
    hidden_on_map: boolean;
}

interface CompendiumTable {
    columns: ColumnOptions[];
    showBaseUrl: string;
    emptyTable: string;
}

export interface CommonCompendiumTableOptions {
    /** What the table lists; also the last part of a dungeon page's URL. */
    type: 'npc' | 'spell';
    tableSelector: string;
    dungeonSelector: string;
    /** The dungeon in the page's URL. The dungeon select does not always offer it: it only lists the mapped dungeons of
     * the visitor's game version. */
    dungeonId: number;
    dungeonSlugsById: Record<number, string>;
    searchUrl: string;
    dungeonBaseUrl: string;
    npcShowBaseUrl: string;
    spellShowBaseUrl: string;
    assetsBaseUrl: string;
    bossIconUrl: string;
    bossClassificationIds: number[];
}

/**
 * The table of the NPC and the spell compendium.
 */
export class CommonCompendiumTable extends InlineCode {
    declare options: CommonCompendiumTableOptions;

    activate() {
        super.activate();

        let {columns, showBaseUrl, emptyTable} = this.options.type === 'npc' ? this._npcTable() : this._spellTable();

        let table = initDataTable(this.options.tableSelector, {
            ajax: {
                url: this.options.searchUrl,
                data: (data: Record<string, unknown>) => {
                    data.dungeon_id = this.options.dungeonId;
                },
            },
            columns: columns,
            createdRow: (row, data) => {
                let {id, name} = data as {id: number, name: string};

                $(row).css('cursor', 'pointer').on('click', event => {
                    if ($(event.target).closest('a').length === 0) {
                        window.location.href = `${showBaseUrl}/${id}-${slugify(name)}`;
                    }
                });
            },
            drawCallback: () => {
                if (typeof $WowheadPower !== 'undefined') {
                    $WowheadPower.refreshLinks();
                }
            },
            language: {
                emptyTable: emptyTable,
            },
        });

        // The page of the chosen dungeon keeps the URL, the header's dungeon selection and the dungeon context in sync.
        // The select can also hold a season or an expansion, which have no page of their own
        $(this.options.dungeonSelector).on('change', event => {
            let dungeonSlug = this.options.dungeonSlugsById[$(event.currentTarget).val() as number];

            if (dungeonSlug) {
                window.location.href = `${this.options.dungeonBaseUrl}/${dungeonSlug}/${this.options.type}`;
            } else {
                table.ajax.reload();
            }
        });
    }

    _npcTable(): CompendiumTable {
        return {
            columns: [
                this._nameColumn((npc: CompendiumNpc) => this._renderNpc(npc, npc.name)),
                this._dungeonsColumn(),
                this._relatedColumn('spells', (spells: CompendiumSpell[]) => spells
                    .filter(spell => !spell.hidden_on_map)
                    .map(spell => this._renderSpell(spell, lang.get(spell.name)))),
            ],
            showBaseUrl: this.options.npcShowBaseUrl,
            emptyTable: lang.get('js.datatable_no_npcs_in_table'),
        };
    }

    _spellTable(): CompendiumTable {
        return {
            columns: [
                this._nameColumn((spell: CompendiumSpell) => this._renderSpell(spell, spell.name)),
                this._dungeonsColumn(),
                this._relatedColumn('npcs', (npcs: CompendiumNpc[]) => npcs.map(npc => this._renderNpc(npc, lang.get(npc.name)))),
            ],
            showBaseUrl: this.options.spellShowBaseUrl,
            emptyTable: lang.get('js.datatable_no_spells_in_table'),
        };
    }

    _nameColumn<Row>(render: (row: Row) => string): ColumnOptions {
        return {
            data: 'name',
            name: 'name',
            render: (name: string, type: string, row: Row) => render(row),
        };
    }

    _dungeonsColumn(): ColumnOptions {
        return {
            data: 'dungeon_names',
            name: 'dungeon_id',
            searchable: false,
        };
    }

    _relatedColumn<Related>(name: string, render: (related: Related[]) => string[]): ColumnOptions {
        return {
            data: name,
            name: name,
            orderable: false,
            searchable: false,
            render: (related: Related[] | null) => render(related ?? []).join(''),
        };
    }

    /**
     * @param name Translated; an NPC of another row only has its translation key.
     */
    _renderNpc(npc: CompendiumNpc, name: string | null): string {
        return Handlebars.templates['npc']({
            ...getHandlebarsDefaultVariables(),
            compendium_url: `${this.options.npcShowBaseUrl}/${npc.id}-${slugify(name ?? '')}`,
            portrait_url: `${this.options.assetsBaseUrl}/${npc.enemy_portrait_url}`,
            is_boss: this.options.bossClassificationIds.includes(npc.classification_id),
            boss_icon_url: this.options.bossIconUrl,
            name: name ?? '',
            npc_tooltip: npc.tooltip_data ? JSON.stringify(npc.tooltip_data) : null,
        });
    }

    /**
     * @param name Translated; a spell of another row only has its translation key.
     */
    _renderSpell(spell: CompendiumSpell, name: string | null): string {
        return Handlebars.templates['spell_template']({
            compendium_url: `${this.options.spellShowBaseUrl}/${spell.id}-${slugify(name ?? '')}`,
            wowhead_tooltip_data: spell.wowhead_tooltip_data,
            spell_tooltip: spell.tooltip_data ? JSON.stringify(spell.tooltip_data) : null,
            icon_url: spell.icon_url,
            name: name ?? '',
        });
    }
}
