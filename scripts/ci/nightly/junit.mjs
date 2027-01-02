export const PASSED = 'passed';
export const FAILED = 'failed';
export const SKIPPED = 'skipped';

const SEVERITY = [SKIPPED, PASSED, FAILED];

/**
 * JUnit log => `Class::method` => outcome. The cases of a data provider count as one test: a data set's name
 * can hold any text, and what comes out of here is published.
 *
 * @param {string} xml
 * @returns {Map<string, string>}
 */
export function parseJunit(xml) {
    const results = new Map();
    for (const [, attributes, body] of xml.matchAll(/<testcase\s((?:[^>"]|"[^"]*")*?)(?:\/>|>([\s\S]*?)<\/testcase>)/g)) {
        const testClass = attributes.match(/(?:^|\s)class="([^"]*)"/)?.[1] ?? '';
        const method = (attributes.match(/(?:^|\s)name="([^"]*)"/)?.[1] ?? '').split(' ')[0];
        const test = `${testClass}::${method}`.replace(/[^\p{L}\p{N}_\\:]/gu, '');

        let outcome = PASSED;
        if (/<(failure|error)[\s>/]/.test(body ?? '')) {
            outcome = FAILED;
        } else if (/<skipped[\s>/]/.test(body ?? '')) {
            outcome = SKIPPED;
        }

        const known = results.get(test);
        if (known === undefined || SEVERITY.indexOf(outcome) > SEVERITY.indexOf(known)) {
            results.set(test, outcome);
        }
    }

    return results;
}

/**
 * PHPUnit creates its log when it starts and fills it when it ends, so a process that died leaves an empty one.
 *
 * @param {string} xml
 * @returns {boolean}
 */
export function isComplete(xml) {
    return /<testsuites\s*\/>\s*$|<\/testsuites>\s*$/.test(xml);
}

/**
 * @param {Map<string, string>} results
 * @returns {string[]}
 */
export function failingTests(results) {
    return [...results].filter(([, outcome]) => outcome === FAILED).map(([test]) => test).sort();
}
