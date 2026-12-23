import path from 'node:path';
import {API} from 'typescript/unstable/sync';
import {findBladeInlinePaths, INLINE_INCLUDE, readSources, REGISTRY_FILE} from './inline-registry.mjs';

/**
 * Inline classes that are still JavaScript, so their options have no type to compare with. An entry
 * whose class has a type fails the check.
 */
export const UNTYPED_INLINE_PATHS = [
    'common/general/menuitemsanchor',
    'common/group/composition',
    'common/maps/killzonessidebar',
];

/** Read by inlinemanager.ts for every class, so no class has to read them itself. */
const COMMON_KEYS = ['dependencies', 'dependenciesById'];

const PHP_TOKEN = /\/\*[\s\S]*?\*\/|(?:\/\/|#(?!\[))[^\n]*|'(?:\\[\s\S]|[^'\\])*'|"(?:\\[\s\S]|[^"\\])*"|\?->|\?\?=?|=>|->|::|\.\.\.|[=!<>]=+|\$?[A-Za-z_\\][\w\\]*|\d[\w.]*|[^\s]/g;

/** TypeScript's internal flags, which `typescript/unstable/sync` does not export */
const TYPE_FLAGS_ANY = 1;
const SYMBOL_FLAGS_OPTIONAL = 16777216;

/**
 * @typedef {{text: string, start: number}} PhpToken
 * @typedef {{always: Set<string>, sometimes: Set<string>}} SentKeys The keys a PHP array has on every
 *          render, and those it has on some.
 * @typedef {{path: string, file: string, line: number, sent: SentKeys}} BladeInlineOptions
 * @typedef {{className: string, isUntyped: boolean, anyKeys: string[], required: string[], optional: string[]}} InlineOptionsType
 */

/**
 * Reads which option keys every `@include('common.general.inline', [...])` sends. The keys come from
 * the source, not from a render: the values are not looked at.
 *
 * @param {{file: string, content: string}[]} bladeSources
 * @returns {{includes: BladeInlineOptions[], errors: string[]}}
 */
export function findBladeInlineOptions(bladeSources) {
    const includes = [];
    const errors = [];

    for (const source of bladeSources) {
        const {paths} = findBladeInlinePaths([source]);
        const starts = [...source.content.matchAll(INLINE_INCLUDE)].map(match => match.index);
        if (paths.length !== starts.length) {
            errors.push(`${source.file} includes common.general.inline without a literal 'path' string`);
            continue;
        }

        starts.forEach((start, index) => {
            const {path: bladePath, line} = paths[index];
            try {
                const [, args] = splitArguments(tokenizePhp(source.content, source.content.indexOf('(', start)));
                const options = parseArrayEntries(args).find(entry => entry.key === 'options');
                const sent = options === undefined ? noKeys() : readSentKeys(options.value, source.content);

                includes.push({path: bladePath, file: source.file, line, sent});
            } catch (error) {
                errors.push(`${source.file}:${line} (${bladePath}): ${error.message}`);
            }
        });
    }

    return {includes, errors};
}

/**
 * @param {string} text
 * @returns {number}
 */
function depthChange(text) {
    return Number(['[', '(', '{'].includes(text)) - Number([']', ')', '}'].includes(text));
}

/**
 * @param {string} code
 * @param {number} start Index of an opening bracket.
 * @returns {PhpToken[]} Every token from that bracket up to and including the one that closes it, without comments.
 */
function tokenizePhp(code, start) {
    const tokens = [];
    let depth = 0;

    PHP_TOKEN.lastIndex = start;
    for (let match = PHP_TOKEN.exec(code); match !== null; match = PHP_TOKEN.exec(code)) {
        const text = match[0];
        if (/^(\/\*|\/\/|#(?!\[))/.test(text)) {
            continue;
        }

        tokens.push({text, start: match.index});
        depth += depthChange(text);
        if (depth === 0) {
            return tokens;
        }
    }

    throw new Error('a bracket is never closed');
}

/**
 * @param {PhpToken[]} tokens
 * @param {string} separator
 * @returns {PhpToken[][]} The parts between the separators that are not inside brackets.
 */
function splitTokens(tokens, separator) {
    const parts = [[]];
    let depth = 0;

    for (const token of tokens) {
        depth += depthChange(token.text);
        if (depth === 0 && token.text === separator) {
            parts.push([]);
        } else {
            parts.at(-1).push(token);
        }
    }

    return parts;
}

/**
 * @param {PhpToken[]} tokens Including the brackets around them.
 * @returns {PhpToken[][]}
 */
function splitArguments(tokens) {
    return splitTokens(tokens.slice(1, -1), ',').filter(part => part.length > 0);
}

/**
 * @param {PhpToken[]} tokens
 * @param {string} opening
 * @returns {boolean} Whether the bracket that starts the tokens closes at their very end.
 */
function isBracketed(tokens, opening) {
    let depth = 0;

    return tokens[0]?.text === opening && tokens.findIndex(({text}) => {
        depth += depthChange(text);

        return depth === 0;
    }) === tokens.length - 1;
}

/**
 * @param {PhpToken[]} tokens An array literal.
 * @returns {{key: string, value: PhpToken[]}[]}
 */
function parseArrayEntries(tokens) {
    if (!isBracketed(tokens, '[')) {
        throw new Error(`cannot read the keys of '${toSource(tokens)}'`);
    }

    return splitArguments(tokens).map(entry => {
        const [key, ...value] = splitTokens(entry, '=>');
        if (key.length !== 1 || value.length !== 1 || !/^(['"])[^$]*\1$/.test(key[0].text)) {
            throw new Error(`cannot read the key of '${toSource(entry)}'`);
        }

        return {key: key[0].text.slice(1, -1), value: value[0]};
    });
}

/**
 * Follows the forms the views build their options with: an array literal, `array_merge()`, a ternary,
 * and a variable that the same view only assigns array literals to.
 *
 * @param {PhpToken[]} tokens A PHP expression.
 * @param {string} content The view it is in.
 * @returns {SentKeys}
 */
function readSentKeys(tokens, content) {
    if (isBracketed(tokens, '(')) {
        return readSentKeys(tokens.slice(1, -1), content);
    }

    if (tokens[0]?.text === 'array_merge' && isBracketed(tokens.slice(1), '(')) {
        return splitArguments(tokens.slice(1))
            .map(argument => readSentKeys(argument, content))
            .reduce((merged, keys) => ({
                always: merged.always.union(keys.always),
                sometimes: merged.sometimes.union(keys.sometimes).difference(merged.always).difference(keys.always),
            }), noKeys());
    }

    const [, branches, ...furtherTernaries] = splitTokens(tokens, '?');
    if (branches !== undefined && furtherTernaries.length === 0) {
        return eitherOf(splitTokens(branches, ':').map(branch => readSentKeys(branch, content)));
    }

    if (tokens.length === 1 && /^\$\w+$/.test(tokens[0].text)) {
        return eitherOf(findAssignedArrays(tokens[0].text, content).map(array => readSentKeys(array, content)));
    }

    return {always: new Set(parseArrayEntries(tokens).map(entry => entry.key)), sometimes: new Set()};
}

/**
 * @param {SentKeys[]} alternatives What each way through the view sends.
 * @returns {SentKeys}
 */
function eitherOf(alternatives) {
    const always = alternatives.map(keys => keys.always).reduce((common, keys) => common.intersection(keys));

    return {
        always,
        sometimes: alternatives.reduce((all, keys) => all.union(keys.always).union(keys.sometimes), new Set()).difference(always),
    };
}

/**
 * @param {string} variable
 * @param {string} content
 * @returns {PhpToken[][]} Every array literal the view assigns to the variable.
 */
function findAssignedArrays(variable, content) {
    const writes = [...content.matchAll(new RegExp(`\\${variable}\\s*(\\[[^\\]]*\\]\\s*)*(\\?\\?|\\+)?=(?![=>])\\s*`, 'g'))]
        .map(match => ({start: match.index + match[0].length, isWhole: match[1] === undefined && match[2] === undefined}));

    if (writes.length === 0 || writes.some(({start, isWhole}) => !isWhole || content[start] !== '[')) {
        throw new Error(`${variable} is not only assigned array literals in this view`);
    }

    return writes.map(({start}) => tokenizePhp(content, start));
}

/**
 * @param {PhpToken[]} tokens
 * @returns {string}
 */
function toSource(tokens) {
    return tokens.map(token => token.text).join(' ').slice(0, 80);
}

/** @returns {SentKeys} */
function noKeys() {
    return {always: new Set(), sometimes: new Set()};
}

/**
 * Asks the TypeScript compiler for the type of `options` on every class in the inline registry.
 *
 * @param {string} rootDir
 * @param {string} registryFile
 * @param {string} configFile
 * @returns {Map<string, InlineOptionsType>} By Blade path.
 */
export function readInlineOptionsTypes(rootDir, registryFile = REGISTRY_FILE, configFile = 'tsconfig.json') {
    const api = new API({cwd: rootDir});

    try {
        const configPath = path.join(rootDir, configFile);
        const {checker, program} = api.updateSnapshot({openProjects: [configPath]}).getProject(configPath);
        const registryModule = checker.getSymbolAtLocation(program.getSourceFile(path.join(rootDir, registryFile)));
        const registry = checker.getTypeOfSymbol(checker.getMemberInModuleExports(registryModule, 'INLINE_CODE_CLASSES'));
        const typeOfProperty = (type, name) => checker.getTypeOfSymbol(checker.getPropertyOfType(type, name));

        return new Map(checker.getPropertiesOfType(registry).map(entry => {
            const inlineClass = checker.getTypeOfSymbol(entry);
            const options = typeOfProperty(typeOfProperty(inlineClass, 'prototype'), 'options');
            const keys = checker.getPropertiesOfType(options).filter(key => !COMMON_KEYS.includes(key.name));
            const isOptional = key => (key.flags & SYMBOL_FLAGS_OPTIONAL) !== 0;

            return [entry.name, {
                className: inlineClass.getSymbol().name,
                isUntyped: (options.flags & TYPE_FLAGS_ANY) !== 0 || checker.getIndexInfosOfType(options).length > 0,
                anyKeys: keys.filter(key => (checker.getTypeOfSymbol(key).flags & TYPE_FLAGS_ANY) !== 0).map(key => key.name),
                required: keys.filter(key => !isOptional(key)).map(key => key.name),
                optional: keys.filter(isOptional).map(key => key.name),
            }];
        }));
    } finally {
        api.close();
    }
}

/**
 * Compares the option keys the Blade views send with the ones the inline classes' types name.
 *
 * @param {{includes: BladeInlineOptions[], errors: string[]}} bladeOptions
 * @param {Map<string, InlineOptionsType>} optionsTypes By Blade path.
 * @param {string[]} untypedPaths Blade paths to leave out.
 * @returns {string[]} One message per problem; empty when the two sides agree.
 */
export function compareInlineOptions(bladeOptions, optionsTypes, untypedPaths = []) {
    const problems = [
        ...bladeOptions.errors,
        ...bladeOptions.includes.filter(include => !optionsTypes.has(include.path))
            .map(({path: bladePath, file, line}) => `${file}:${line} includes '${bladePath}', which has no class to compare with`),
    ];

    for (const [bladePath, {className, isUntyped, anyKeys, required, optional}] of optionsTypes) {
        if (untypedPaths.includes(bladePath)) {
            if (!isUntyped) {
                problems.push(`${className} types its options: remove '${bladePath}' from UNTYPED_INLINE_PATHS`);
            }
            continue;
        }
        if (isUntyped) {
            problems.push(`${className} reads its options as any: give it a 'declare options: ...' that names every key`);
            continue;
        }

        const includes = bladeOptions.includes.filter(include => include.path === bladePath);
        const declared = new Set([...required, ...optional]);

        for (const key of anyKeys) {
            problems.push(`${className} types its option '${key}' as any`);
        }
        for (const {file, line, sent} of includes) {
            for (const key of required.filter(key => !sent.always.has(key))) {
                problems.push(`${file}:${line} does not ${sent.sometimes.has(key) ? 'always ' : ''}send '${key}', which ${className} needs`);
            }
            for (const key of sent.always.union(sent.sometimes).difference(declared)) {
                if (!COMMON_KEYS.includes(key)) {
                    problems.push(`${file}:${line} sends '${key}', which the options type of ${className} does not name`);
                }
            }
        }
        for (const key of optional.filter(key => !includes.some(({sent}) => sent.always.has(key) || sent.sometimes.has(key)))) {
            problems.push(`${className} reads the option '${key}', which no Blade view sends`);
        }
    }

    return problems;
}

/**
 * Checks the options of every inline class in the repository.
 *
 * @param {string} rootDir
 * @returns {string[]} One message per problem; empty when the two sides agree.
 */
export function checkInlineOptions(rootDir) {
    return compareInlineOptions(
        findBladeInlineOptions(readSources(rootDir, ['resources/views/**/*.blade.php'])),
        readInlineOptionsTypes(rootDir),
        UNTYPED_INLINE_PATHS,
    );
}
