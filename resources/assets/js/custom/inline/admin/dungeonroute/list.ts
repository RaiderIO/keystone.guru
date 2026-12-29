import {initDataTable} from '../../datatable.ts';
import {InlineCode} from '../../inlinecode.ts';
import {refreshTooltips, showSuccessNotification} from '../../layouts/app.ts';

export interface AdminDungeonRouteListOptions {
    tableSelector: string;
    deleteSelector: string;
    copyMdtStringSelector: string;
}

export class AdminDungeonRouteList extends InlineCode {
    declare options: AdminDungeonRouteListOptions;

    activate() {
        super.activate();

        $(this.options.deleteSelector).on('click', function (event) {
            if (!confirm(lang.get('js.route_delete_permanently_confirm'))) {
                event.preventDefault();
            }
        });

        $(this.options.copyMdtStringSelector).on('click', function () {
            navigator.clipboard.writeText($(this).data('mdt-string')).then(function () {
                showSuccessNotification(lang.get('js.copied_to_clipboard'));
            });
        });

        initDataTable(this.options.tableSelector, {
            order: [[6, 'desc']],
            lengthMenu: [50, 100, 200],
            drawCallback: () => {
                refreshTooltips();
            }
        });
    }
}
