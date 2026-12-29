// @vitest-environment node
import path from 'node:path';
import {pathToFileURL} from 'node:url';
import * as sass from 'sass';
import {describe, expect, it} from 'vitest';
import {createSassImporter} from './sass.mjs';

const rootDir = path.resolve(import.meta.dirname, '..', '..');

describe('legacy color functions', () => {
    /**
     * @param {string} value
     * @returns {string}
     */
    function compileValue(value) {
        const entry    = path.join(rootDir, 'resources/assets/sass/test.scss');
        const importer = createSassImporter(rootDir);

        return sass.compileString(`@import "variables";\na { b: ${value}; }`, {
            url:                 pathToFileURL(entry),
            importer,
            importers:           [importer],
            silenceDeprecations: ['import'],
        }).css;
    }

    it.each([
        ['red(#123456)', '18'],
        ['green(#123456)', '52'],
        ['blue(#123456)', '86'],
        ['red(rgb(99.25, 0, 0))', '99'],
        ['green(rgb(0, 99.25, 0))', '99'],
        ['blue(rgb(0, 0, 99.25))', '99'],
        ['lighten(#336699, 20%)', '#6699cc'],
        ['darken(#6699cc, 20%)', '#336699'],
    ])('variables_given%s_returns%s', (call, expected) => {
        expect(compileValue(call)).toContain(`b: ${expected};`);
    });
});
