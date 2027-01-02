import fs from 'node:fs';
import path from 'node:path';
import parser from 'php-array-parser';
import {transformSync} from 'esbuild';

/**
 * The translation groups (lang/<locale>/<group>.php) every page gets. A lookup of a group that is
 * neither here nor in LANG_NAME_GROUPS renders the raw key. lang.test.mjs finds the literal
 * lang.get() calls only: add the group by hand when a key comes from PHP or the database, such as
 * the name of a model.
 */
export const LANG_GROUPS = [
    'affixes',
    'classes',
    'combatlogdatatypes',
    'combatlogeventtypes',
    'datatables',
    'dungeons',
    'enemies',
    'factions',
    'gameserverregions',
    'gameversions',
    'js',
    'leafletdraw',
    'mapicontypes',
    'mapping',
    'npcclassifications',
    'races',
    'specializations',
    'spelldispeltype',
    'spellmechanic',
    'spellmisstypes',
    'spellschools',
];

/**
 * The groups of the second bundle, for the pages with the `lang-names` section: those with a map
 * and the npc and spell tables of the compendium.
 */
export const LANG_NAME_GROUPS = ['npcs', 'spells'];

/**
 * Builds the per-locale translation bundles: public/js/lang-{locale}-{version}.js with
 * LANG_GROUPS and public/js/lang-names-{locale}-{version}.js with LANG_NAME_GROUPS.
 *
 * Replaces the old webpack-only mechanism (generated require.context entries +
 * laravel-localization-loader). laravel-localization-loader is a thin wrapper around
 * php-array-loader, which itself wraps php-array-parser — we use php-array-parser directly and
 * replicate php-array-loader's exact source preprocessing so parsing semantics are identical.
 *
 * @param {string} rootDir
 * @param {string} version
 * @param {boolean} production
 * @returns {string[]} The locales that were built.
 */
export function buildLangBundles(rootDir, version, production) {
    const langRoot = path.join(rootDir, 'lang');
    const outDir   = path.join(rootDir, 'public', 'js');
    fs.mkdirSync(outDir, {recursive: true});

    const locales = fs.readdirSync(langRoot)
        .filter(entry => fs.statSync(path.join(langRoot, entry)).isDirectory());

    const buildLocales = parseBuildLocales(process.env.BUILD_LOCALES);
    // Parsing en_US takes ~20s, so it is read at most once and only when a bundle needs it
    let fallbackGroups = null;
    const getFallbackGroups = () => fallbackGroups ??= readLocaleGroups(langRoot, 'en_US');

    // A locale's AI sibling is parsed for both bundles; only the last locale read is kept, since
    // holding every parsed locale costs more memory than the build has
    let lastRead = {locale: null, groups: null};
    const getLocaleGroups = locale => {
        if (lastRead.locale !== locale) {
            lastRead = {locale, groups: readLocaleGroups(langRoot, locale)};
        }

        return lastRead.groups;
    };

    const built = [];
    for (const locale of locales) {
        if (!shouldBuildLocale(locale, process.env.APP_ENV, buildLocales)) {
            continue;
        }

        // Mirrors Laravel's server-side __() fallback (the locale's AI sibling, then en_US), so a
        // key a locale's translators haven't caught up on yet still renders instead of showing the
        // raw key.
        const aiLocale = `${locale}_ai`;
        const groups   = locale === 'en_US'
            ? getFallbackGroups()
            : mergeTranslationsWithFallback(
                locales.includes(aiLocale)
                    ? mergeTranslationsWithFallback(getLocaleGroups(locale), getLocaleGroups(aiLocale))
                    : getLocaleGroups(locale),
                getFallbackGroups(),
            );

        // Same runtime behavior as the old generated bundles: populate the Lang instance that
        // bootstrap.ts (app-{version}.js) created with empty messages.
        // The locale is set explicitly: Lang.js otherwise infers it from <html lang>, which drops
        // the `_ai` suffix the message keys carry, so every lookup in an *_ai locale misses (#4566)
        const code = `(function () {
    var locale = ${JSON.stringify(locale)};
    var messages = ${JSON.stringify(getMessages(locale, groups, LANG_GROUPS))};
    if (typeof window !== 'undefined' && window.Lang) {
        if (window.lang && typeof window.lang.setMessages === 'function') {
            window.lang.setMessages(messages);
            window.lang.setLocale(locale);
        } else {
            window.lang = new window.Lang({messages: messages, locale: locale});
        }
    }
})();
`;

        // Loads after the bundle above, whose setMessages() replaces every message
        const namesCode = `if (window.lang) {
    Object.assign(window.lang.messages, ${JSON.stringify(getMessages(locale, groups, LANG_NAME_GROUPS))});
}
`;

        for (const [name, source] of [[`lang-${locale}`, code], [`lang-names-${locale}`, namesCode]]) {
            fs.writeFileSync(
                path.join(outDir, `${name}-${version}.js`),
                production ? transformSync(source, {minify: true}).code : source,
            );
        }
        built.push(locale);
    }

    const skipped = locales.length - built.length;
    if (skipped > 0) {
        console.log(`lang: built ${built.join(', ')} - set BUILD_LOCALES=<locale>[,<locale>] or 'all' to also build the other ${skipped}`);
    }

    const missing = buildLocales.filter(locale => locale !== 'all' && !locales.includes(locale));
    if (missing.length > 0) {
        console.warn(`BUILD_LOCALES: no lang/ directory for ${missing.join(', ')} - nothing built for those`);
    }

    return built;
}

/**
 * @param {string|undefined} value Comma-separated locale names, or `all`.
 * @returns {string[]}
 */
export function parseBuildLocales(value) {
    return (value ?? '').split(',').map(entry => entry.trim()).filter(Boolean);
}

/**
 * A full run over every locale takes minutes, which makes `npm run watch` unusable, so a local
 * build does en_US only unless BUILD_LOCALES asks for more - that opt-in is the only way to see a
 * non-en_US locale in dev at all, since the page 404s on a bundle that was never built (#4566).
 *
 * @param {string}            locale       The locale directory under lang/.
 * @param {string|undefined}  appEnv       The APP_ENV the build runs under.
 * @param {string[]}          buildLocales Locales explicitly requested via BUILD_LOCALES.
 * @returns {boolean}
 */
export function shouldBuildLocale(locale, appEnv, buildLocales) {
    if (appEnv !== 'local') {
        return true;
    }

    return locale === 'en_US' || buildLocales.includes('all') || buildLocales.includes(locale);
}

/**
 * Mirrors php-array-loader's preprocessing: drop everything up to and including the `return`
 * keyword, then strip a trailing `?>` before parsing. php-array-loader replaces that tag with `_`,
 * which php-array-parser rejects as a syntax error.
 *
 * @param {string} source
 * @returns {Object}
 */
export function parsePhpTranslationFile(source) {
    const ret = source.indexOf('return') + 'return'.length;
    let expression = source.substr(ret);
    expression = expression.replace(/\?>\s*$/, '');

    return parser.parse(expression);
}

/**
 * @param {string} locale
 * @param {Object<string, *>} groups
 * @param {string[]} names The groups to take; one the locale does not have is left out.
 * @returns {Object<string, *>} The groups keyed the way Lang.js looks them up.
 */
function getMessages(locale, groups, names) {
    return Object.fromEntries(
        names.filter(name => name in groups).map(name => [`${locale}.${name}`, groups[name]]),
    );
}

/**
 * Parses the `lang/<locale>/*.php` files that ship into a map of group name (the file's basename) to its
 * parsed translations. Returns an empty map when the locale has no lang/ directory.
 *
 * @param {string} langRoot
 * @param {string} locale
 * @returns {Object<string, *>}
 */
function readLocaleGroups(langRoot, locale) {
    const localeDir = path.join(langRoot, locale);
    if (!fs.existsSync(localeDir)) {
        return {};
    }

    const groups = {};
    for (const group of [...LANG_GROUPS, ...LANG_NAME_GROUPS]) {
        const file = path.join(localeDir, `${group}.php`);
        if (fs.existsSync(file)) {
            groups[group] = parsePhpTranslationFile(fs.readFileSync(file, 'utf8'));
        }
    }

    return groups;
}

/**
 * Deep-merges a locale's parsed translations under the fallback's (en_US's), key by key and
 * group by group, so a bundle carries every key the fallback has even where the locale's own
 * file omits it. A locale value wins whenever the key exists on its side, except an empty string
 * where the fallback has text: that is an untranslated key, and it takes the fallback's value just
 * as the server side's EmptyTranslationFallbackTranslator does. A value that isn't a plain
 * object (a scalar, or a PHP list array) is taken from whichever side has it wholesale, never
 * merged element-wise; Laravel differs there (it falls back per list index, and treats an empty
 * array as missing), which no lang file currently relies on.
 *
 * @param {*} localeValue
 * @param {*} fallbackValue
 * @returns {*}
 */
export function mergeTranslationsWithFallback(localeValue, fallbackValue) {
    if (localeValue === undefined) {
        return fallbackValue;
    }
    if (fallbackValue === undefined) {
        return localeValue;
    }
    if (localeValue === '' && typeof fallbackValue === 'string') {
        return fallbackValue;
    }
    if (!isPlainObject(localeValue) || !isPlainObject(fallbackValue)) {
        return localeValue;
    }

    const merged = {};
    for (const key of new Set([...Object.keys(fallbackValue), ...Object.keys(localeValue)])) {
        merged[key] = mergeTranslationsWithFallback(localeValue[key], fallbackValue[key]);
    }

    return merged;
}

/**
 * @param {*} value
 * @returns {boolean} Whether value is a plain (associative) object, as opposed to a PHP list
 * array, a scalar, or null.
 */
function isPlainObject(value) {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}
