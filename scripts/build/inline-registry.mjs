import fs from 'node:fs';
import path from 'node:path';
import fg from 'fast-glob';

export const REGISTRY_FILE = 'resources/assets/js/custom/inline/inlineregistry.ts';
export const WINDOW_EXPORTS_FILE = 'resources/assets/js/custom/windowexports.ts';

export const INLINE_INCLUDE = /@include\(\s*(['"])common\.general\.inline\1/g;
const PATH_KEY = /(['"])path\1\s*=>\s*/;
const QUOTED_LITERAL = /^(['"])([A-Za-z0-9_/]+)\1/;
const REGISTRY_ENTRY = /^\s*(['"])([^'"]+)\1\s*:\s*([A-Za-z_$][\w$]*)\s*,?\s*$/gm;
const TOP_LEVEL_DECLARATION = /^(?:export\s+)?(?:async\s+)?(class|function\*?|const|let|var)\s+([A-Za-z_$][\w$]*)/gm;

/**
 * Finds the `path` of every `@include('common.general.inline', [...])` in the given Blade sources.
 *
 * @param {{file: string, content: string}[]} bladeSources
 * @returns {{paths: {path: string, file: string, line: number}[], errors: string[]}}
 */
export function findBladeInlinePaths(bladeSources) {
    const paths = [];
    const errors = [];

    for (const {file, content} of bladeSources) {
        for (const {index: start} of content.matchAll(INLINE_INCLUDE)) {
            const line = content.slice(0, start).split('\n').length;
            // An include's arguments end before the next include at the latest
            const end = content.indexOf('@include', start + 1);
            const args = content.slice(start, end === -1 ? undefined : end);

            const key = args.match(PATH_KEY);
            const literal = key === null ? null : args.slice(key.index + key[0].length).match(QUOTED_LITERAL);
            if (literal === null) {
                errors.push(`${file}:${line} includes common.general.inline without a literal 'path' string`);
                continue;
            }

            paths.push({path: literal[2], file, line});
        }
    }

    return {paths, errors};
}

/**
 * @param {string} registrySource The source of inlineregistry.ts.
 * @returns {Map<string, string>} Blade path => class name.
 */
export function parseInlineRegistry(registrySource) {
    const entries = new Map();
    for (const match of registrySource.matchAll(REGISTRY_ENTRY)) {
        entries.set(match[2], match[3]);
    }

    return entries;
}

/**
 * @param {string} windowExportsSource The source of windowexports.ts.
 * @returns {Set<string>} The names it puts on window.
 */
export function parseWindowExports(windowExportsSource) {
    const body = windowExportsSource.match(/Object\.assign\(\s*window\s*,\s*\{([\s\S]*?)\}\s*\)/);

    return new Set(body === null ? [] : [...body[1].matchAll(/^\s*([A-Za-z_$][\w$]*)\s*,?\s*$/gm)].map(match => match[1]));
}

/**
 * @param {string[]} sources Script sources.
 * @returns {Map<string, string>} Top-level name => declaration keyword (class, function, const, ...).
 */
export function findTopLevelDeclarations(sources) {
    const names = new Map();
    for (const source of sources) {
        for (const match of source.matchAll(TOP_LEVEL_DECLARATION)) {
            if (!names.has(match[2])) {
                names.set(match[2], match[1]);
            }
        }
    }

    return names;
}

/**
 * Compares the Blade inline includes with the registry and the declared inline classes.
 *
 * @param {{paths: {path: string, file: string, line: number}[], errors: string[]}} bladePaths
 * @param {Map<string, string>} registry Blade path => class name.
 * @param {Map<string, string>} inlineDeclarations Top-level names declared in custom/inline/.
 * @returns {string[]} One message per problem; empty when the registry is complete.
 */
export function compareInlineRegistry(bladePaths, registry, inlineDeclarations) {
    const problems = [...bladePaths.errors];

    for (const {path: bladePath, file, line} of bladePaths.paths) {
        if (!registry.has(bladePath)) {
            problems.push(`${file}:${line} includes inline path '${bladePath}', which has no entry in ${REGISTRY_FILE}`);
        }
    }

    const referenced = new Set(bladePaths.paths.map(entry => entry.path));
    for (const [bladePath, className] of registry) {
        if (inlineDeclarations.get(className) !== 'class') {
            problems.push(`${REGISTRY_FILE} maps '${bladePath}' to ${className}, which is not a class declared in custom/inline/`);
        }
        if (!referenced.has(bladePath)) {
            problems.push(`${REGISTRY_FILE} has an entry for '${bladePath}', which no Blade file includes`);
        }
    }

    return problems;
}

/**
 * Finds the names declared at the top level of custom/ that Blade script code references: inline
 * `<script>` blocks and `on*="..."` attributes. JS comments are ignored.
 *
 * @param {{file: string, content: string}[]} bladeSources
 * @param {Map<string, string>} customDeclarations
 * @returns {Map<string, string[]>} Name => Blade files referencing it.
 */
export function findBladeGlobalReferences(bladeSources, customDeclarations) {
    const references = new Map();

    for (const {file, content} of bladeSources) {
        const scripts = [
            ...[...content.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/g)].map(match => match[1]),
            ...[...content.matchAll(/\son[a-z]+="([^"]*)"/g)].map(match => match[1]),
        ].map(stripJsComments).join('\n');

        for (const name of customDeclarations.keys()) {
            const usage = new RegExp(`(?<![\\w$.'"-])${name.replace(/\$/g, '\\$')}(?![\\w$'"-])`);
            if (usage.test(scripts)) {
                references.set(name, [...(references.get(name) ?? []), file]);
            }
        }
    }

    return references;
}

/**
 * Checks the inline registry against the Blade views and the inline classes in the repository.
 *
 * @param {string} rootDir
 * @returns {string[]} One message per problem; empty when the registry is complete.
 */
export function checkInlineRegistry(rootDir) {
    const bladeSources = readSources(rootDir, ['resources/views/**/*.blade.php']);
    const inlineSources = readSources(rootDir, ['resources/assets/js/custom/inline/**/*.{js,ts}', '!**/*.test.{js,ts}']);

    return compareInlineRegistry(
        findBladeInlinePaths(bladeSources),
        parseInlineRegistry(fs.readFileSync(path.join(rootDir, REGISTRY_FILE), 'utf8')),
        findTopLevelDeclarations(inlineSources.map(source => source.content)),
    );
}

/**
 * Build step: throws, failing the build, when the inline registry is incomplete or stale.
 *
 * @param {string} rootDir
 */
export function assertInlineRegistry(rootDir) {
    const problems = checkInlineRegistry(rootDir);
    if (problems.length > 0) {
        throw new Error(`Inline code registry check failed:\n  ${problems.join('\n  ')}`);
    }
}

/**
 * @param {string} rootDir
 * @param {string[]} patterns
 * @returns {{file: string, content: string}[]} Files sorted by path, relative to rootDir.
 */
export function readSources(rootDir, patterns) {
    return fg.sync(patterns, {cwd: rootDir}).sort().map(file => ({
        file,
        content: fs.readFileSync(path.join(rootDir, file), 'utf8'),
    }));
}

/**
 * @param {string} code
 * @returns {string}
 */
function stripJsComments(code) {
    return code.replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|[^:'"\\])\/\/.*$/gm, '$1');
}
