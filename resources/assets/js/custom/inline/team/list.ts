import {InlineCode} from '../inlinecode.ts';

/**
 * @typedef {Object} TeamListOptions
 * @property {string} tableSelector
 */

/**
 * @property {TeamListOptions} options
 */
export class TeamList extends InlineCode {

    constructor(id, bladePath, options) {
        super(id, bladePath, options);

        this._dt = null;
    }

    activate() {
        super.activate();

        this._dt = $(this.options.tableSelector).DataTable(/** @type {any} */ ({
            'searching': false,
            'bLengthChange': false,
            'language': $.extend({}, lang.messages[`${lang.locale}.datatables`], {
                'emptyTable': lang.get('js.datatable_no_teams_in_table')
            })
        }));

        this._dt.on('click', 'tbody td.clickable', function (clickEvent) {
            window.location.href = '/team/' + $(clickEvent.currentTarget).parent().data('teamid');
        });

        this._dt.on('mouseenter', 'tbody tr', function () {
            $(this).addClass('row_selected');
        });

        this._dt.on('mouseleave', 'tbody tr', function () {
            $(this).removeClass('row_selected');
        });
    }
}
