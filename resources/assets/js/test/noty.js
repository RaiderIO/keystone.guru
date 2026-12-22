/**
 * A stand-in for the Noty library on globalThis, the one dependency of the notification helpers in
 * custom/inline/layouts/app.ts. Tests of modules that import those helpers read what was shown from here.
 *
 * @returns {Object[]} The options of every notification shown since, in order. `Noty.button()` answers
 *     `{text, classes, callback, attributes}`.
 */
export function installFakeNoty() {
    const shown = [];

    globalThis.Noty = class {
        static button(text, classes, callback, attributes) {
            return {text, classes, callback, attributes};
        }

        constructor(options) {
            this.options = options;
        }

        show() {
            shown.push(this.options);
        }

        close() {
        }
    };

    return shown;
}

/**
 * @param {Object[]} shown What installFakeNoty() returned.
 * @param {string} type success, info, warning, error or confirm.
 * @returns {string[]} The text of every notification of that type, without its leading icon.
 */
export function shownTexts(shown, type) {
    return shown.filter(options => options.type === type).map(options => options.text.replace(/^<i class="[^"]*"><\/i> /, ''));
}
