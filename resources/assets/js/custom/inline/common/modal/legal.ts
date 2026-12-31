import {ajaxRequest} from '../../../ajaxrequest.ts';
import {InlineCode} from '../../inlinecode.ts';

export interface CommonModalLegalOptions {
    modalSelector: string;
    confirmSelector: string;
    agreeUrl: string;
}

/**
 * Asks a registered user who has not agreed to the terms yet to do so.
 */
export class CommonModalLegal extends InlineCode {
    declare options: CommonModalLegalOptions;

    activate() {
        super.activate();

        bootstrap.Modal.getOrCreateInstance(document.querySelector(this.options.modalSelector)).show();
        $(this.options.confirmSelector).on('click', this._agree.bind(this));
    }

    _agree() {
        ajaxRequest({
            type: 'POST',
            url: this.options.agreeUrl,
            dataType: 'json',
            loading: {disable: this.options.confirmSelector},
            success: () => {
                bootstrap.Modal.getOrCreateInstance(document.querySelector(this.options.modalSelector)).hide();
            }
        });
    }
}
