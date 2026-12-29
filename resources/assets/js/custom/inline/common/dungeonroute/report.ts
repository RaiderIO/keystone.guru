import {ajaxRequest} from '../../../ajaxrequest.ts';
import {InlineCode} from '../../inlinecode.ts';

export interface CommonDungeonRouteReportOptions {
    selectorRoot: string;
    /** "auto" reads it from the element that opened the modal. */
    publicKey: string;
    /** With :publicKey in place of the route's public key. */
    reportUrl: string;
}

export class CommonDungeonRouteReport extends InlineCode {

    declare options: CommonDungeonRouteReportOptions;

    activate() {
        super.activate();
        let self = this;

        // Make the user report modal actually do something
        $(this.options.selectorRoot).find('.dungeonroute_report_submit').unbind('click').bind('click', this._submitDungeonRouteUserReport.bind(this));

        if (this.options.publicKey === 'auto') {
            // Attempt to find the public key from the element that we clicked
            $('#userreport_dungeonroute_modal').on('show.bs.modal', function (showEvent: any) {
                self.options.publicKey = $(showEvent.relatedTarget).data('publickey');

                // If we're still undefined, let us know since it won't work then
                if (typeof self.options.publicKey === 'undefined') {
                    console.error(`Unable to find public key of dungeonroute on relatedTarget!`);
                }
            });
        }
    }

    /**
     * @private
     */
    _submitDungeonRouteUserReport() {
        let publicKey = this.options.publicKey;
        if (typeof publicKey === 'undefined' || publicKey === null || publicKey === '' || publicKey === 'auto') {
            console.error('Not submitting the dungeonroute report: no public key known for the reported route');
            showErrorNotification(lang.get('js.ajax_error_default'));
            return;
        }

        let $root = $(this.options.selectorRoot);

        ajaxRequest({
            type: 'POST',
            url: this.options.reportUrl.replace(':publicKey', publicKey),
            dataType: 'json',
            data: {
                category: $root.find('.dungeonroute_report_category').val(),
                message: $root.find('.dungeonroute_report_message').val(),
                contact_ok: $root.find('.dungeonroute_report_contact_ok').is(':checked') ? 1 : 0
            },
            loading: {
                hide: $root.find('.dungeonroute_report_submit'),
                show: $root.find('.dungeonroute_report_saving'),
            },
            success: function (json) {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('userreport_dungeonroute_modal')).hide();
                showSuccessNotification(lang.get('js.dungeonroute_report_enemy_success'));
            }
        });
    }
}
