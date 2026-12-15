// @ts-nocheck
/**
 * @typedef {Object} CommonDungeonRouteReportOptions
 * @property {string} selectorRoot
 * @property {string} publicKey
 */

/**
 * @property {CommonDungeonRouteReportOptions} options
 */
class CommonDungeonRouteReport extends InlineCode {
    activate() {
        super.activate();
        let self = this;

        // Make the user report modal actually do something
        $(this.options.selectorRoot).find('.dungeonroute_report_submit').unbind('click').bind('click', this._submitDungeonRouteUserReport.bind(this));

        if (this.options.publicKey === 'auto') {
            // Attempt to find the public key from the element that we clicked
            $('#userreport_dungeonroute_modal').on('show.bs.modal', function (showEvent) {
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

        $.ajax({
            type: 'POST',
            url: `/ajax/userreport/dungeonroute/${publicKey}`,
            dataType: 'json',
            data: {
                category: $root.find('.dungeonroute_report_category').val(),
                message: $root.find('.dungeonroute_report_message').val(),
                contact_ok: $root.find('.dungeonroute_report_contact_ok').is(':checked') ? 1 : 0
            },
            beforeSend: function () {
                $root.find('.dungeonroute_report_submit').hide();
                $root.find('.dungeonroute_report_saving').show();
            },
            success: function (json) {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('userreport_dungeonroute_modal')).hide();
                showSuccessNotification(lang.get('js.dungeonroute_report_enemy_success'));
            },
            complete: function () {
                $root.find('.dungeonroute_report_submit').show();
                $root.find('.dungeonroute_report_saving').hide();
            }
        });
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {CommonDungeonRouteReport});
}
