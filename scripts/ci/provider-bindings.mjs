// Compares the plain interface bindings of a Laravel service provider before and after a change, for
// scripts/ci/select-php-tests.mjs. It recognises one shape, a statement directly in register():
//
//     $this->app->bind(FooInterface::class, Foo::class);      (or scoped, or singleton)
//
// plus single `use` imports. Everything else in the file has to be the same code in both versions, with
// every name in it meaning the same class; otherwise the change is reported as a problem.

const BINDING_METHODS = ['bind', 'scoped', 'singleton'];

// Behind one of these a statement of register() may not run, or not in every environment.
const FLOW_KEYWORDS = new Set([
    'return', 'throw', 'exit', 'die', 'goto', 'yield',
    'endif', 'endwhile', 'endfor', 'endforeach', 'endswitch', 'enddeclare',
]);

const TOKEN_PATTERN = new RegExp([
    '(?<space>\\s+)',
    '(?<comment>//[^\\r\\n]*|#(?!\\[)[^\\r\\n]*|/\\*[\\s\\S]*?\\*/)',
    '(?<string>\'(?:[^\'\\\\]|\\\\[\\s\\S])*\'|"(?:[^"\\\\]|\\\\[\\s\\S])*")',
    '(?<name>\\\\?[A-Za-z_\\x80-\\uffff][\\w\\x80-\\uffff]*(?:\\\\[A-Za-z_\\x80-\\uffff][\\w\\x80-\\uffff]*)*)',
    '(?<variable>\\$[A-Za-z_\\x80-\\uffff][\\w\\x80-\\uffff]*)',
    '(?<number>\\d[\\w.]*)',
    '(?<unsupported><<<|\\?>|[`\'"])',
    '(?<symbol>[\\s\\S])',
].join('|'), 'y');

const NAME_IN_STRING_PATTERN = /\\?[A-Za-z_\x80-\uffff][\w\x80-\uffff]*(?:\\[A-Za-z_\x80-\uffff][\w\x80-\uffff]*)*/g;
const OPERATOR_PATTERN = /^[-+*./%&|^<>=?!:~@]$/;

/**
 * @typedef {{text: string, type: string, spaced: boolean}} Token `spaced` when white space or a comment precedes it
 * @typedef {{method: string, abstract: string, concrete: string, position: number}} Binding `position` is
 *     the number of tokens of other code before it
 * @typedef {{bindings: Map<string, Binding>, rest: string[], restNames: Set<string>}} Provider
 * @typedef {{abstract: string, concretes: string[]}} BindingChange `concretes` holds the class bound before and the one bound after
 */

/**
 * @param {string} base The provider before the change
 * @param {string} head The provider after it
 * @returns {{problem: string}|{changes: BindingChange[]}}
 */
export function compareProviderBindings(base, head) {
    const before = parseProvider(base);
    const after = parseProvider(head);
    if (before === null || after === null) {
        return {problem: 'is not a provider whose bindings can be read'};
    }
    if (before.rest.length !== after.rest.length || before.rest.some((token, index) => token !== after.rest[index])) {
        return {problem: 'changes more than plain interface bindings'};
    }

    const boundConcretes = new Set([...before.bindings.values(), ...after.bindings.values()].map(({concrete}) => concrete));
    const changes = [];
    for (const abstract of new Set([...before.bindings.keys(), ...after.bindings.keys()])) {
        const old = before.bindings.get(abstract);
        const current = after.bindings.get(abstract);
        if (old !== undefined && current !== undefined) {
            if (old.method !== current.method) {
                return {problem: `changes the lifetime of ${abstract}`};
            }
            if (old.position !== current.position) {
                return {problem: `moves the binding of ${abstract} past other code`};
            }
            if (old.concrete === current.concrete) {
                continue;
            }
        }
        if (after.restNames.has(abstract)) {
            return {problem: `also uses ${abstract} outside its plain interface bindings`};
        }
        if (boundConcretes.has(abstract)) {
            return {problem: `changes ${abstract}, which another binding resolves to`};
        }

        changes.push({abstract, concretes: [...new Set([old, current].flatMap(binding => binding === undefined ? [] : [binding.concrete]))]});
    }

    return {changes};
}

/**
 * @param {string} content
 * @returns {?Provider} Null for a file whose bindings cannot be told apart from the rest of its code
 */
export function parseProvider(content) {
    const tokens = tokenize(content);
    if (tokens === null) {
        return null;
    }

    const imports = new Map();
    /** @type {Array<{method: string, abstract: string, concrete: string, position: number}>} */
    const statements = [];
    /** @type {Token[]} */
    const rest = [];
    let namespace = null;
    let classes = 0;
    let registers = 0;
    let inRegister = false;
    let braces = 0;
    let brackets = 0;

    for (let index = 0; index < tokens.length; index++) {
        const token = tokens[index];
        const keyword = token.type === 'name' ? token.text.toLowerCase() : null;

        if (braces === 0 && brackets === 0) {
            if (keyword === 'use') {
                const imported = readImport(tokens, index);
                if (imported === null || imports.has(imported.alias)) {
                    return null;
                }
                imports.set(imported.alias, imported.className);
                index += imported.length - 1;
                continue;
            }
            if (keyword === 'namespace') {
                if (namespace !== null || tokens[index + 1]?.type !== 'name' || tokens[index + 2]?.text !== ';') {
                    return null;
                }
                namespace = tokens[index + 1].text;
            }
            if (keyword === 'class' && tokens[index - 1]?.text !== ':') {
                classes++;
            }
        }

        if (braces === 1 && brackets === 0 && keyword === 'function' && tokens[index + 1]?.text.toLowerCase() === 'register') {
            registers++;
            inRegister = true;
        }

        if (inRegister && braces >= 2 && brackets === 0) {
            if (FLOW_KEYWORDS.has(keyword)) {
                return null;
            }

            const binding = braces === 2 && [';', '{', '}'].includes(tokens[index - 1].text) ? readBinding(tokens, index) : null;
            if (binding !== null) {
                statements.push({...binding, position: rest.length});
                index += binding.length - 1;
                continue;
            }
        }

        if (token.type === 'symbol') {
            if (token.text === '{') {
                braces++;
            } else if (token.text === '}') {
                braces--;
                inRegister &&= braces >= 2;
            } else if (token.text === '(' || token.text === '[') {
                brackets++;
            } else if (token.text === ')' || token.text === ']') {
                brackets--;
            }
        }
        rest.push(token);
    }

    if (namespace === null || classes !== 1 || registers !== 1 || braces !== 0 || brackets !== 0) {
        return null;
    }

    const resolve = name => resolveClassName(name, namespace, imports);
    const bindings = new Map();
    for (const statement of statements) {
        const abstract = resolve(statement.abstract);
        if (bindings.has(abstract)) {
            return null;
        }
        bindings.set(abstract, {...statement, abstract, concrete: resolve(statement.concrete)});
    }

    const restNames = new Set();
    const restTokens = rest.map((token, index) => {
        const names = classNamesIn(token).map(resolve);
        names.forEach(name => restNames.add(name));
        if (token.type === 'string') {
            restNames.add(token.text.slice(1, -1).replaceAll('\\\\', '\\').replace(/^\\/, ''));
        }
        const separated = token.spaced && OPERATOR_PATTERN.test(token.text) && OPERATOR_PATTERN.test(rest[index - 1]?.text ?? '');

        return JSON.stringify([separated, token.text, ...names]);
    });

    return {bindings, rest: restTokens, restNames};
}

/**
 * @returns {?Token[]} Null when the file holds syntax this does not read (heredoc, a closing tag, backticks)
 */
function tokenize(content) {
    if (!/^<\?php\s/.test(content)) {
        return null;
    }

    const tokens = [];
    let spaced = false;
    TOKEN_PATTERN.lastIndex = '<?php'.length;
    while (TOKEN_PATTERN.lastIndex < content.length) {
        const {groups} = TOKEN_PATTERN.exec(content);
        const [type, text] = Object.entries(groups).find(([, value]) => value !== undefined);
        // A closing tag inside a line comment ends that comment and leaves PHP
        if (type === 'unsupported' || (type === 'comment' && text.includes('?>'))) {
            return null;
        }
        if (type === 'space' || type === 'comment') {
            spaced = true;
            continue;
        }
        tokens.push({text, type, spaced});
        spaced = false;
    }

    return tokens;
}

/**
 * `use Foo\Bar;` or `use Foo\Bar as Baz;`; null for a grouped, function or constant import.
 */
function readImport(tokens, index) {
    const className = tokens[index + 1];
    if (className?.type !== 'name') {
        return null;
    }

    const fqcn = className.text.replace(/^\\/, '');
    if (tokens[index + 2]?.text === ';') {
        return {className: fqcn, alias: fqcn.split('\\').at(-1).toLowerCase(), length: 3};
    }
    if (tokens[index + 2]?.text.toLowerCase() === 'as' && tokens[index + 3]?.type === 'name' && tokens[index + 4]?.text === ';') {
        return {className: fqcn, alias: tokens[index + 3].text.toLowerCase(), length: 5};
    }

    return null;
}

function readBinding(tokens, index) {
    const text = offset => tokens[index + offset]?.text;
    const matches = (offset, expected) => expected.every((value, position) => text(offset + position) === value);
    const isName = offset => tokens[index + offset]?.type === 'name';

    if (!matches(0, ['$this', '-', '>', 'app', '-', '>']) || !BINDING_METHODS.includes(text(6)) || text(7) !== '('
        || !isName(8) || !matches(9, [':', ':', 'class', ',']) || !isName(13) || !matches(14, [':', ':', 'class'])) {
        return null;
    }

    const end = text(17) === ',' ? 18 : 17;

    return matches(end, [')', ';']) ? {method: text(6), abstract: text(8), concrete: text(13), length: end + 2} : null;
}

/**
 * Every name a token holds, whether or not it is a class: a double quoted string can hold code.
 */
function classNamesIn(token) {
    if (token.type === 'name') {
        return [token.text];
    }

    return token.type === 'string' && token.text.startsWith('"') ? token.text.match(NAME_IN_STRING_PATTERN) ?? [] : [];
}

function resolveClassName(name, namespace, imports) {
    if (name.startsWith('\\')) {
        return name.slice(1);
    }

    const [first, ...others] = name.split('\\');

    return [imports.get(first.toLowerCase()) ?? `${namespace}\\${first}`, ...others].join('\\');
}
