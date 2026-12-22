/**
 * Registers the `t` helper on a Handlebars instance: {{t 'key'}} renders lang/<locale>/js.php's `key`;
 * use {{{t 'key'}}} for translations holding markup. The global `lang` is resolved at render time,
 * so messages loaded after registration (the lang-<locale>-<version>.js bundle) are picked up.
 *
 * @param handlebars The Handlebars instance to register the helper on.
 */
export function registerTranslationHelper(handlebars: typeof Handlebars): void {
    handlebars.registerHelper('t', function (key: string) {
        return lang.get('js.' + key);
    });
}
