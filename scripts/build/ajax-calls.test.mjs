// @vitest-environment node
import path from 'node:path';
import {describe, expect, it} from 'vitest';
import {AJAX_CALL_EXEMPTIONS, AJAX_URL_EXEMPTIONS, findAjaxViolations} from './ajax-calls.mjs';
import {readSources} from './inline-registry.mjs';

const rootDir = path.resolve(import.meta.dirname, '..', '..');
const FILE = 'resources/assets/js/custom/a.ts';

describe('findAjaxViolations', () => {
    it.each([
        '$.ajax({url: url})',
        '$.ajax ({url: url})',
        'let xhr = $.ajax($.extend({}, options))',
    ])('findAjaxViolations_givenDirectCall_returnsItsLine (%s)', (code) => {
        const result = findAjaxViolations([{file: FILE, content: `first();\n${code};`}]);

        expect(result).toEqual([`${FILE}:2 calls $.ajax(), use ajaxRequest() of custom/ajaxrequest.ts`]);
    });

    it.each([
        "'/ajax/tag'",
        '"/ajax/tag"',
        '`/ajax/tag/${id}`',
        '`${origin}/ajax/tag`',
    ])('findAjaxViolations_givenHardCodedUrl_returnsItsLine (%s)', (url) => {
        const result = findAjaxViolations([{file: FILE, content: `first();\najaxRequest({url: ${url}});`}]);

        expect(result).toEqual([`${FILE}:2 has a hard-coded /ajax/ url, pass it as an Inline Code option made with route()`]);
    });

    it('findAjaxViolations_givenTheHelperAndExemptFiles_returnsNone', () => {
        const [callFile] = AJAX_CALL_EXEMPTIONS;
        const [urlFile] = AJAX_URL_EXEMPTIONS;

        const result = findAjaxViolations([
            {file: 'resources/assets/js/custom/ajaxrequest.ts', content: '$.ajax({})'},
            {file: callFile, content: '$.ajax({})'},
            {file: urlFile, content: "'/ajax/tag'"},
        ]);

        expect(result).toEqual([]);
    });

    it('findAjaxViolations_givenAnExemptionForOneOfTheTwo_stillReportsTheOther', () => {
        const callFile = [...AJAX_CALL_EXEMPTIONS].find(file => !AJAX_URL_EXEMPTIONS.has(file));
        const urlFile = [...AJAX_URL_EXEMPTIONS].find(file => !AJAX_CALL_EXEMPTIONS.has(file));

        const result = findAjaxViolations([{file: callFile, content: "'/ajax/tag'"}, {file: urlFile, content: '$.ajax({})'}]);

        expect(result).toHaveLength(2);
    });

    it('findAjaxViolations_givenRepository_findsNoneOutsideTheExemptions', () => {
        const sources = readSources(rootDir, [
            'resources/assets/js/custom/**/*.{js,ts}',
            '!resources/assets/js/custom/**/*.test.{js,ts}',
            'resources/views/**/*.blade.php',
        ]);

        const result = findAjaxViolations(sources);

        expect(sources.length).toBeGreaterThan(0);
        expect(result).toEqual([]);
    });
});
