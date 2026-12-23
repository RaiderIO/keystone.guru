import {InlineCode} from '../../inlinecode.ts';

export interface CommonFormsPasswordInputOptions {
    /** The password input whose contents are revealed. */
    inputSelector: string;
    /** The button that toggles between hidden and revealed. */
    toggleSelector: string;
}

/**
 * Lets the user reveal what they typed into a password field, so a typo on a phone keyboard can be
 * caught before submitting. The button keeps one fixed accessible name ("Show password") and
 * reports its state through aria-pressed, the pattern screen readers announce as a toggle.
 */
export class CommonFormsPasswordInput extends InlineCode {

    declare options: CommonFormsPasswordInputOptions;

    activate() {
        super.activate();

        $(this.options.toggleSelector).unbind('click').bind('click', this._toggle.bind(this));
    }

    /**
     * @private
     */
    _toggle() {
        this._setRevealed($(this.options.inputSelector).attr('type') === 'password');
    }

    /**
     * @private
     */
    _setRevealed(revealed: boolean) {
        $(this.options.inputSelector).attr('type', revealed ? 'text' : 'password');

        $(this.options.toggleSelector)
            .attr('aria-pressed', revealed ? 'true' : 'false')
            .find('i')
            .toggleClass('fa-eye', !revealed)
            .toggleClass('fa-eye-slash', revealed);
    }
}
