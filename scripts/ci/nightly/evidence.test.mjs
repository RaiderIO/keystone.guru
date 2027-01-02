// @vitest-environment node
import {describe, expect, it, vi} from 'vitest';
import {classifyRun, NIGHTLY_GROUP, NOT_SELECTED, NOT_THERE_YET, UNKNOWN, WHOLE_SUITE} from './evidence.mjs';
import {FAILED} from './junit.mjs';

const FOO = 'Tests\\Unit\\FooTest::foo';
const DECLARED = 'public function foo(): void';

/**
 * @param {{nightly?: ?string, head?: ?string, base?: ?string}} sources The file of the test class on each commit
 */
function classify({mode = 'selected', parents = ['head', 'base'], outcomes = new Map(), nightlyOnly = false, ...sources} = {}) {
    const all = {nightly: DECLARED, head: null, base: DECLARED, ...sources};
    const selectionOf = vi.fn(() => mode === undefined || mode === null ? null : {mode, parents});
    const result = classifyRun({
        run: {id: 9, outcomes}, tests: [FOO], isNightlyOnly: () => nightlyOnly, selectionOf, nightlySha: 'nightly',
        sourceAt: (sha, file) => file === 'tests/Unit/FooTest.php' ? all[sha] : undefined,
    });

    return {kind: result.get(FOO), selectionOf};
}

describe('classifyRun', () => {
    it('gives the outcome of a test that ran, without reading the log', () => {
        const {kind, selectionOf} = classify({outcomes: new Map([[FOO, FAILED]])});

        expect(kind).toBe(FAILED);
        expect(selectionOf).not.toHaveBeenCalled();
    });

    it.each([
        ['a selection left it out', {}, NOT_SELECTED],
        ['a selection of nothing left it out', {mode: 'none'}, NOT_SELECTED],
        ['only the pull request itself had it', {base: null, head: DECLARED}, NOT_SELECTED],
        ['the class was not there yet', {base: null}, NOT_THERE_YET],
        ['the class was there without the test', {base: 'public function fooBar(): void'}, NOT_THERE_YET],
        ['its class inherits it', {nightly: 'class FooTest extends BaseTest', base: 'class FooTest extends BaseTest'}, NOT_SELECTED],
        ['the whole suite ran', {mode: 'full'}, WHOLE_SUITE],
        ['the whole suite ran before the test was there', {mode: 'full', base: null}, NOT_THERE_YET],
        ['the whole suite ran on demand', {mode: 'full', parents: []}, WHOLE_SUITE],
        ['the log has no selection', {mode: null}, UNKNOWN],
        ['the log does not say what was merged', {parents: []}, UNKNOWN],
        ['it is in the Nightly group', {nightlyOnly: true}, NIGHTLY_GROUP],
    ])('tells why a test did not run when %s', (_, input, kind) => {
        expect(classify(input).kind).toBe(kind);
    });
});
