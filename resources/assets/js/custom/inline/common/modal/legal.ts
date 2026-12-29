import {InlineCode} from '../../inlinecode.ts';

export interface CommonModalLegalOptions {
    modalSelector: string;
    confirmSelector: string;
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
        let $confirm = $(this.options.confirmSelector);

        $.ajax({
            type: 'POST',
            url: '/ajax/profile/legal',
            dataType: 'json',
            beforeSend: () => {
                $confirm.attr('disabled', 'disabled');
            },
            success: () => {
                bootstrap.Modal.getOrCreateInstance(document.querySelector(this.options.modalSelector)).hide();
            },
            complete: () => {
                $confirm.removeAttr('disabled');
            }
        });
    }
}
