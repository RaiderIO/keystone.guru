import type {Api} from 'datatables.net';
import {InlineCode} from '../inlinecode.ts';

export interface TeamListOptions {
    tableSelector: string;
}

export class TeamList extends InlineCode {
    declare options: TeamListOptions;
    declare _dt: Api | null;

    constructor(id: string, bladePath: string, options: TeamListOptions) {
        super(id, bladePath, options);

        this._dt = null;
    }

    activate() {
        super.activate();

        this._dt = $(this.options.tableSelector).DataTable(({
            'searching': false,
            'bLengthChange': false,
            'language': $.extend({}, lang.messages[`${lang.locale}.datatables`], {
                'emptyTable': lang.get('js.datatable_no_teams_in_table')
            })
        } as any));

        this._dt.on('click', 'tbody td.clickable', function (clickEvent) {
            window.location.href = '/team/' + $(clickEvent.currentTarget as Element).parent().data('teamid');
        });

        this._dt.on('mouseenter', 'tbody tr', function () {
            $(this).addClass('row_selected');
        });

        this._dt.on('mouseleave', 'tbody tr', function () {
            $(this).removeClass('row_selected');
        });
    }
}
