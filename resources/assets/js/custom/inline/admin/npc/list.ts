import {initDataTable} from '../../datatable.ts';
import {InlineCode} from '../../inlinecode.ts';

interface NpcRow {
    id: number;
    enemy_forces?: {enemy_forces: number} | null;
    classification: {name: string} | null;
}

export interface AdminNpcListOptions {
    tableSelector: string;
    listUrl: string;
}

export class AdminNpcList extends InlineCode {
    declare options: AdminNpcListOptions;

    activate() {
        super.activate();

        initDataTable(this.options.tableSelector, {
            ajax: {
                url: this.options.listUrl
            },
            columns: [
                {
                    title: lang.get('js.id_label'),
                    data: 'id',
                    name: 'id'
                },
                {
                    title: lang.get('js.name_label'),
                    data: 'name',
                    name: 'name'
                },
                {
                    title: lang.get('js.dungeons_label'),
                    data: 'dungeon_names',
                    name: 'dungeon_id'
                },
                {
                    title: lang.get('js.enemy_forces_label'),
                    data: 'enemy_forces',
                    name: 'enemy_forces',
                    searchable: false,
                    render: (data: unknown, type: string, row: NpcRow) => row.enemy_forces?.enemy_forces ?? 0
                },
                {
                    title: lang.get('js.enemy_count_label'),
                    data: 'enemy_count',
                    name: 'enemy_count',
                    searchable: false
                },
                {
                    title: lang.get('js.classification_label'),
                    data: 'classification.name',
                    name: 'classification.name',
                    searchable: false,
                    render: (data: unknown, type: string, row: NpcRow) =>
                        row.classification === null ? 'Unknown' : lang.get(row.classification.name)
                },
                {
                    title: lang.get('js.actions_label'),
                    data: 'id',
                    name: 'id',
                    orderable: false,
                    searchable: false,
                    render: (id: number) => `<a class="btn btn-primary" href="/admin/npc/${id}">` +
                        `    <i class="fas fa-edit"></i> ${lang.get('js.edit_label')}` +
                        `</a>`
                }
            ],
            language: {
                emptyTable: lang.get('js.datatable_no_npcs_in_table')
            }
        });
    }
}
