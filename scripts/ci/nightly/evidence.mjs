import {testClassToFile} from '../select-php-tests.mjs';

export const NOT_SELECTED = 'not-selected';
export const WHOLE_SUITE = 'whole-suite';
export const NOT_THERE_YET = 'not-there-yet';
export const NIGHTLY_GROUP = 'nightly-group';
export const UNKNOWN = 'unknown';

/**
 * How a pull request's own run dealt with each test: the outcome when the test ran, else why it did not. Only
 * a run that made a selection can have missed a test, and only one that was there to select.
 *
 * @param {{
 *     run: {id: number, outcomes: Map<string, string>},
 *     tests: string[],
 *     isNightlyOnly: (test: string) => boolean,
 *     selectionOf: (runId: number) => ?{mode: string, parents: string[]},
 *     sourceAt: (sha: string, file: string) => ?string,
 *     nightlySha: string,
 * }} input `parents` are the two commits the run's checkout merged. `sourceAt` returns null for a file that is not there.
 * @returns {Map<string, string>}
 */
export function classifyRun({run, tests, isNightlyOnly, selectionOf, sourceAt, nightlySha}) {
    const declares = (sha, test) => {
        const [testClass, method] = test.split('::');
        const source = sourceAt(sha, testClassToFile(testClass));

        return {inFile: source !== null && new RegExp(`function\\s+${method}\\b`, 'u').test(source), hasFile: source !== null};
    };
    const wasThere = (test, parents) => {
        // An inherited test is not in the file of its class, tonight either; then the file has to do.
        const inherited = !declares(nightlySha, test).inFile;

        // Master first: it nearly always has the test, and pull requests share it.
        return [...parents].reverse().some(sha => {
            const {inFile, hasFile} = declares(sha, test);

            return inherited ? hasFile : inFile;
        });
    };

    let selection;
    const whyNot = test => {
        if (isNightlyOnly(test)) {
            return NIGHTLY_GROUP;
        }
        selection ??= selectionOf(run.id) ?? {mode: null, parents: []};
        if (selection.mode === 'full') {
            return selection.parents.length > 0 && !wasThere(test, selection.parents) ? NOT_THERE_YET : WHOLE_SUITE;
        }
        if (selection.mode === null || selection.parents.length === 0) {
            return UNKNOWN;
        }

        return wasThere(test, selection.parents) ? NOT_SELECTED : NOT_THERE_YET;
    };

    return new Map(tests.map(test => [test, run.outcomes.get(test) ?? whyNot(test)]));
}
