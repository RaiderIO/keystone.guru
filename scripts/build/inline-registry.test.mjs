// @vitest-environment node
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import {describe, expect, it} from 'vitest';
import {
    assertInlineRegistry,
    checkInlineRegistry,
    compareInlineRegistry,
    findBladeGlobalReferences,
    findBladeInlinePaths,
    findTopLevelDeclarations,
    parseInlineRegistry,
    parseWindowExports,
    readSources,
    REGISTRY_FILE,
    WINDOW_EXPORTS_FILE,
} from './inline-registry.mjs';

const rootDir = path.resolve(import.meta.dirname, '..', '..');

describe('findBladeInlinePaths', () => {
    it('findBladeInlinePaths_givenSingleAndMultiLineIncludes_returnsEveryPathWithItsLine', () => {
        const bladeSources = [{
            file: 'a.blade.php',
            content: [
                `@include('common.general.inline', ['path' => 'some/page', 'options' => []])`,
                `<div></div>`,
                `@include("common.general.inline", [`,
                `    'options' => ['nested' => ['x' => 1]],`,
                `    "path" => "other/page",`,
                `])`,
                `@include('common.general.inlinemanager')`,
            ].join('\n'),
        }];

        const result = findBladeInlinePaths(bladeSources);

        expect(result.errors).toEqual([]);
        expect(result.paths).toEqual([
            {path: 'some/page', file: 'a.blade.php', line: 1},
            {path: 'other/page', file: 'a.blade.php', line: 3},
        ]);
    });

    it('findBladeInlinePaths_givenNonLiteralPath_reportsError', () => {
        const bladeSources = [{
            file: 'a.blade.php',
            content: `<p></p>\n@include('common.general.inline', ['path' => $path])\n@include('other', ['path' => 'not/inline'])`,
        }];

        const result = findBladeInlinePaths(bladeSources);

        expect(result.paths).toEqual([]);
        expect(result.errors).toEqual([`a.blade.php:2 includes common.general.inline without a literal 'path' string`]);
    });
});

describe('parseInlineRegistry', () => {
    it('parseInlineRegistry_givenRegistrySource_returnsPathToClassMap', () => {
        const source = `/** 'not/an': Entry */\nconst INLINE_CODE_CLASSES = Object.freeze({\n    'some/page': SomePage,\n    'other/page': OtherPage,\n});\n`;

        const result = parseInlineRegistry(source);

        expect([...result]).toEqual([['some/page', 'SomePage'], ['other/page', 'OtherPage']]);
    });
});

describe('findTopLevelDeclarations', () => {
    it('findTopLevelDeclarations_givenScriptAndModuleDeclarations_returnsBoth', () => {
        const result = findTopLevelDeclarations([
            `function scriptHelper() {}\nexport function moduleHelper() {}\nexport const MODULE_CONSTANT = 1;\n    export class Indented {}`,
        ]);

        expect(Object.fromEntries(result)).toEqual({scriptHelper: 'function', moduleHelper: 'function', MODULE_CONSTANT: 'const'});
    });
});

describe('compareInlineRegistry', () => {
    const declarations = findTopLevelDeclarations([
        `class SomePage extends InlineCode {}\nfunction helper() {}\n    class Indented {}`,
    ]);

    it('compareInlineRegistry_givenCompleteRegistry_returnsNoProblems', () => {
        const bladePaths = {paths: [{path: 'some/page', file: 'a.blade.php', line: 3}], errors: []};

        const result = compareInlineRegistry(bladePaths, new Map([['some/page', 'SomePage']]), declarations);

        expect(result).toEqual([]);
    });

    it('compareInlineRegistry_givenBladePathWithoutEntry_reportsIt', () => {
        const bladePaths = {
            paths: [
                {path: 'some/page', file: 'a.blade.php', line: 3},
                {path: 'missing/page', file: 'b.blade.php', line: 7},
            ],
            errors: [],
        };

        const result = compareInlineRegistry(bladePaths, new Map([['some/page', 'SomePage']]), declarations);

        expect(result).toEqual([`b.blade.php:7 includes inline path 'missing/page', which has no entry in ${REGISTRY_FILE}`]);
    });

    it('compareInlineRegistry_givenEntryNamingNoClass_reportsIt', () => {
        const bladePaths = {
            paths: [
                {path: 'a/page', file: 'a.blade.php', line: 1},
                {path: 'b/page', file: 'a.blade.php', line: 2},
            ],
            errors: [],
        };

        const result = compareInlineRegistry(bladePaths, new Map([['a/page', 'helper'], ['b/page', 'Indented']]), declarations);

        expect(result).toEqual([
            `${REGISTRY_FILE} maps 'a/page' to helper, which is not a class declared in custom/inline/`,
            `${REGISTRY_FILE} maps 'b/page' to Indented, which is not a class declared in custom/inline/`,
        ]);
    });

    it('compareInlineRegistry_givenEntryNoBladeFileIncludes_reportsIt', () => {
        const bladePaths = {paths: [], errors: []};

        const result = compareInlineRegistry(bladePaths, new Map([['some/page', 'SomePage']]), declarations);

        expect(result).toEqual([`${REGISTRY_FILE} has an entry for 'some/page', which no Blade file includes`]);
    });

    it('compareInlineRegistry_givenBladeErrors_reportsThem', () => {
        const bladePaths = {paths: [], errors: ['a.blade.php:1 bad include']};

        const result = compareInlineRegistry(bladePaths, new Map(), declarations);

        expect(result).toEqual(['a.blade.php:1 bad include']);
    });
});

describe('checkInlineRegistry', () => {
    it('checkInlineRegistry_givenRepository_returnsNoProblems', () => {
        const result = checkInlineRegistry(rootDir);

        expect(result).toEqual([]);
    });

    it('assertInlineRegistry_givenBladePathWithoutEntry_throws', () => {
        const tmpRoot = fs.mkdtempSync(path.join(os.tmpdir(), 'inline-registry-'));
        try {
            writeFile(tmpRoot, 'resources/views/page.blade.php', `@include('common.general.inline', ['path' => 'some/page'])\n@include('common.general.inline', ['path' => 'missing/page'])`);
            writeFile(tmpRoot, 'resources/assets/js/custom/inline/some/page.js', 'class SomePage extends InlineCode {}');
            writeFile(tmpRoot, REGISTRY_FILE, `const INLINE_CODE_CLASSES = Object.freeze({\n    'some/page': SomePage,\n});`);

            expect(() => assertInlineRegistry(tmpRoot))
                .toThrow(`resources/views/page.blade.php:2 includes inline path 'missing/page', which has no entry`);
        } finally {
            fs.rmSync(tmpRoot, {recursive: true, force: true});
        }
    });
});

describe('window exports', () => {
    it('findBladeGlobalReferences_givenScriptsAttributesAndComments_returnsOnlyCodeReferences', () => {
        const declarations = new Map([['refreshTooltips', 'function'], ['copyToClipboard', 'function'], ['Spell', 'class'], ['unused', 'function']]);
        const bladeSources = [{
            file: 'a.blade.php',
            content: [
                `<p>Spell refreshTooltips</p>`,
                `<a onclick="copyToClipboard('x')"></a>`,
                `<script>`,
                `    // Spell in a comment`,
                `    /** @type {Spell} */`,
                `    let url = 'https://example.com'; refreshTooltips();`,
                `    obj.unused();`,
                `</script>`,
            ].join('\n'),
        }];

        const result = findBladeGlobalReferences(bladeSources, declarations);

        expect([...result.keys()].sort()).toEqual(['copyToClipboard', 'refreshTooltips']);
    });

    it('windowExports_givenRepository_listsEveryCustomNameBladeReferences', () => {
        const declarations = findTopLevelDeclarations(
            readSources(rootDir, ['resources/assets/js/custom/**/*.{js,ts}', '!**/*.test.{js,ts}']).map(source => source.content),
        );
        const references = findBladeGlobalReferences(readSources(rootDir, ['resources/views/**/*.blade.php']), declarations);
        const exported = parseWindowExports(fs.readFileSync(path.join(rootDir, WINDOW_EXPORTS_FILE), 'utf8'));

        const missing = [...references.keys()].filter(name => !exported.has(name)).sort();

        expect(references.size).toBeGreaterThan(0);
        expect(missing).toEqual([]);
    });

    it('parseWindowExports_givenObjectAssign_returnsNames', () => {
        const result = parseWindowExports(`Object.assign(window, {\n    DungeonMap,\n    slugify,\n});`);

        expect([...result]).toEqual(['DungeonMap', 'slugify']);
    });
});

/**
 * @param {string} root
 * @param {string} file
 * @param {string} content
 */
function writeFile(root, file, content) {
    fs.mkdirSync(path.dirname(path.join(root, file)), {recursive: true});
    fs.writeFileSync(path.join(root, file), content);
}
