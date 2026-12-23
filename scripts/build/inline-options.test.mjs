// @vitest-environment node
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import {describe, expect, it} from 'vitest';
import {
    checkInlineOptions,
    compareInlineOptions,
    findBladeInlineOptions,
    readInlineOptionsTypes,
} from './inline-options.mjs';

const rootDir = path.resolve(import.meta.dirname, '..', '..');

/** Starting the TypeScript compiler takes seconds on a busy machine. */
const COMPILER_TIMEOUT = 60_000;

/**
 * @param {string} content
 * @returns {{always: string[], sometimes: string[]}} What the only include in the view sends.
 */
function readSent(content) {
    const {includes, errors} = findBladeInlineOptions([{file: 'a.blade.php', content}]);
    expect(errors).toEqual([]);
    expect(includes).toHaveLength(1);

    return {always: [...includes[0].sent.always], sometimes: [...includes[0].sent.sometimes]};
}

describe('findBladeInlineOptions', () => {
    it('findBladeInlineOptions_givenArrayLiteral_returnsItsTopLevelKeys', () => {
        const content = [
            `<p>it's here</p>`,
            `@include('common.general.inline', ['id' => $id, 'path' => 'some/page', 'options' => [`,
            `    'selector' => '#a], [' . $id,`,
            `    // Isn't 'commented' => 1,`,
            `    /* 'nor' => 'this' */`,
            `    "url" => route('x', ['nested' => $a?->b ?? [1, 2]]),`,
            `    'verdicts' => collect($cases)->mapWithKeys(static fn(Verdict $v) => [$v->value => ['label' => $v]]),`,
            `    'state' => $isNew ? null : 1,`,
            `]])`,
            `@include('other', ['options' => ['unrelated' => 1]])`,
        ].join('\n');

        const result = readSent(content);

        expect(result).toEqual({always: ['selector', 'url', 'verdicts', 'state'], sometimes: []});
    });

    it('findBladeInlineOptions_givenNoOptions_returnsNoKeys', () => {
        const result = readSent(`@include('common.general.inline', ['path' => 'some/page'])`);

        expect(result).toEqual({always: [], sometimes: []});
    });

    it('findBladeInlineOptions_givenMergedTernary_returnsTheKeysOfOneBranchAsSometimes', () => {
        const content = `@include('common.general.inline', ['path' => 'some/page', 'options' => array_merge(['a' => 1], $b === null ? ['c' => 1] : ['c' => 2, 'd' => array_merge($b, [])])])`;

        const result = readSent(content);

        expect(result).toEqual({always: ['a', 'c'], sometimes: ['d']});
    });

    it('findBladeInlineOptions_givenVariable_returnsTheKeysOfEveryAssignment', () => {
        const content = [
            `<?php`,
            `$inlineOptions = ['a' => 1];`,
            `$inlineOptionsOfAnother = ['z' => 1];`,
            `if ($isAdmin && $inlineOptions == []) {`,
            `    $inlineOptions = ['a' => 1, 'b' => 2];`,
            `}`,
            `?>`,
            `@include('common.general.inline', ['path' => 'some/page', 'options' => $inlineOptions])`,
        ].join('\n');

        const result = readSent(content);

        expect(result).toEqual({always: ['a'], sometimes: ['b']});
    });

    it.each([
        ['a function call', `buildOptions()`, `cannot read the keys of 'buildOptions ( )'`],
        ['an unassigned variable', `$options`, `$options is not only assigned array literals in this view`],
        ['a key set later', `$later`, `$later is not only assigned array literals in this view`],
        ['a computed key', `[$key => 1]`, `cannot read the key of '$key => 1'`],
        ['a spread array', `[...$more]`, `cannot read the key of '... $more'`],
        ['a nested ternary', `$a ? [] : ($b) ? [] : []`, `cannot read the keys of '$a ? [ ] : ( $b ) ? [ ] : [ ]'`],
    ])('findBladeInlineOptions_givenOptionsFrom %s_reportsError', (description, options, expected) => {
        const content = `<?php $later = ['a' => 1]; $later['b'] = 2; ?>\n@include('common.general.inline', ['path' => 'some/page', 'options' => ${options}])`;

        const result = findBladeInlineOptions([{file: 'a.blade.php', content}]);

        expect(result.includes).toEqual([]);
        expect(result.errors).toEqual([`a.blade.php:2 (some/page): ${expected}`]);
    });
});

describe('readInlineOptionsTypes', () => {
    it('readInlineOptionsTypes_givenRegistry_returnsTheKeysOfEveryClass', () => {
        const fixtureDir = fs.mkdtempSync(path.join(os.tmpdir(), 'inline-options-'));
        try {
            fs.writeFileSync(path.join(fixtureDir, 'tsconfig.json'), JSON.stringify({
                compilerOptions: {strict: true, noEmit: true, types: []},
                include: ['*.ts'],
            }));
            fs.writeFileSync(path.join(fixtureDir, 'registry.ts'), [
                `interface BaseOptions { dependencies?: string[]; inherited: string; loose: any }`,
                `interface PageOptions extends BaseOptions { sometimes?: number }`,
                `class InlineCode { declare options: Record<string, any>; }`,
                `class Page extends InlineCode { declare options: PageOptions; }`,
                `class Untyped extends InlineCode {}`,
                `export const INLINE_CODE_CLASSES = Object.freeze({'some/page': Page, 'some/untyped': Untyped});`,
            ].join('\n'));

            const result = readInlineOptionsTypes(fixtureDir, 'registry.ts');

            expect(Object.fromEntries(result)).toEqual({
                'some/page': {className: 'Page', isUntyped: false, anyKeys: ['loose'], required: ['inherited', 'loose'], optional: ['sometimes']},
                'some/untyped': {className: 'Untyped', isUntyped: true, anyKeys: [], required: [], optional: []},
            });
        } finally {
            fs.rmSync(fixtureDir, {recursive: true, force: true});
        }
    }, COMPILER_TIMEOUT);
});

describe('compareInlineOptions', () => {
    const bladeOptions = (...sources) => findBladeInlineOptions(sources.map((options, index) => ({
        file: `${index}.blade.php`,
        content: `@include('common.general.inline', ['path' => 'some/page', 'options' => ${options}])`,
    })));
    const optionsTypes = (type) => new Map([['some/page', {
        className: 'SomePage', isUntyped: false, anyKeys: [], required: [], optional: [], ...type,
    }]]);

    it('compareInlineOptions_givenMatchingSides_returnsNoProblems', () => {
        const result = compareInlineOptions(
            bladeOptions(`['dependencies' => ['x'], 'a' => 1]`, `['a' => 1, 'b' => 2]`),
            optionsTypes({required: ['a'], optional: ['b']}),
        );

        expect(result).toEqual([]);
    });

    it('compareInlineOptions_givenViewWithoutNeededKey_reportsThatView', () => {
        const result = compareInlineOptions(
            bladeOptions(`['a' => 1]`, `[]`, `$x ? ['a' => 1] : []`),
            optionsTypes({required: ['a']}),
        );

        expect(result).toEqual([
            `1.blade.php:1 does not send 'a', which SomePage needs`,
            `2.blade.php:1 does not always send 'a', which SomePage needs`,
        ]);
    });

    it('compareInlineOptions_givenOptionalKeyNoViewSends_reportsTheClass', () => {
        const result = compareInlineOptions(bladeOptions(`[]`, `[]`), optionsTypes({optional: ['a']}));

        expect(result).toEqual([`SomePage reads the option 'a', which no Blade view sends`]);
    });

    it('compareInlineOptions_givenKeyTheClassDoesNotName_reportsTheView', () => {
        const result = compareInlineOptions(bladeOptions(`['a' => 1, 'renamed' => 1]`), optionsTypes({required: ['a']}));

        expect(result).toEqual([`0.blade.php:1 sends 'renamed', which the options type of SomePage does not name`]);
    });

    it('compareInlineOptions_givenLooseTypes_reportsTheClass', () => {
        const untyped = compareInlineOptions(bladeOptions(`['a' => 1]`), optionsTypes({isUntyped: true}));
        const anyKey = compareInlineOptions(bladeOptions(`['a' => 1]`), optionsTypes({required: ['a'], anyKeys: ['a']}));

        expect(untyped).toEqual([`SomePage reads its options as any: give it a 'declare options: ...' that names every key`]);
        expect(anyKey).toEqual([`SomePage types its option 'a' as any`]);
    });

    it('compareInlineOptions_givenUntypedPath_skipsItUntilTheClassIsTyped', () => {
        const untyped = compareInlineOptions(bladeOptions(`['a' => 1]`), optionsTypes({isUntyped: true}), ['some/page']);
        const typed = compareInlineOptions(bladeOptions(`['a' => 1]`), optionsTypes({required: ['a']}), ['some/page']);

        expect(untyped).toEqual([]);
        expect(typed).toEqual([`SomePage types its options: remove 'some/page' from UNTYPED_INLINE_PATHS`]);
    });

    it('compareInlineOptions_givenPathWithoutClass_reportsTheView', () => {
        const result = compareInlineOptions(bladeOptions(`['a' => 1]`), new Map());

        expect(result).toEqual([`0.blade.php:1 includes 'some/page', which has no class to compare with`]);
    });

    it('compareInlineOptions_givenUnreadableView_reportsItsError', () => {
        const result = compareInlineOptions(bladeOptions(`buildOptions()`), optionsTypes({}));

        expect(result).toEqual([`0.blade.php:1 (some/page): cannot read the keys of 'buildOptions ( )'`]);
    });
});

describe('checkInlineOptions', () => {
    it('checkInlineOptions_givenRepository_returnsNoProblems', () => {
        const result = checkInlineOptions(rootDir);

        expect(result).toEqual([]);
    }, COMPILER_TIMEOUT);
});
