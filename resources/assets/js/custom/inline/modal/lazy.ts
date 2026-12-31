import {ajaxRequest} from '../../ajaxrequest.ts';
import {InlineCode} from '../inlinecode.ts';
import {refreshTooltips} from '../layouts/app.ts';

export interface ModalLazyOptions {
    id: string;
    ajax_url: string;
}

export class ModalLazy extends InlineCode {
    declare options: ModalLazyOptions;
    /** The modal's contents are fetched the first time it is shown. */
    declare loaded: boolean;

    activate() {
        super.activate();

        let self = this;

        this.loaded = false;

        // When the modal is shown
        $(this.options.id).on('shown.bs.modal', function () {
            if (self.loaded) {
                return;
            }

            // request the html from the server using ajax
            ajaxRequest<string>({
                type: 'GET',
                url: self.options.ajax_url,
                dataType: 'html',
                success: function (data) {
                    $(self.options.id).find('.probootstrap-modal-content').html(data);
                    self.loaded = true;

                    refreshSelectPickers();
                    refreshTooltips();

                    $(self.options.id).trigger('modallazy:loaded');
                }
            })
        });
    }
}
