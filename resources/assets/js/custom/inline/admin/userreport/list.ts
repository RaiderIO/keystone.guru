import {initDataTable} from '../../datatable.ts';
import {InlineCode} from '../../inlinecode.ts';
import {refreshTooltips, showSuccessNotification} from '../../layouts/app.ts';

export interface AdminUserReportListOptions {
    tableSelector: string;
}

export class AdminUserReportList extends InlineCode {
    declare options: AdminUserReportListOptions;

    activate() {
        super.activate();

        let self = this;

        // Bound to the table: the buttons on the other pages are not in the document yet
        $(this.options.tableSelector).on('click', '.mark_as_handled_btn', function () {
            self._markAsHandled($(this));
        });

        initDataTable(this.options.tableSelector, {
            drawCallback: () => {
                refreshTooltips();
            }
        });
    }

    _markAsHandled($button: JQuery) {
        $.ajax({
            type: 'PUT',
            url: `/ajax/userreport/${$button.data('id')}/status`,
            dataType: 'json',
            data: {
                status: 1
            },
            success: () => {
                showSuccessNotification(lang.get('js.user_report_handled_success'));

                $(this.options.tableSelector).DataTable().row($button.closest('tr')).remove().draw();
            },
        });
    }
}
