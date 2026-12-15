// @vitest-environment node
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import {afterEach, beforeEach, describe, expect, it} from 'vitest';
import {buildLibBundle, expandScriptList} from './concat.mjs';

const rootDir = path.resolve(import.meta.dirname, '..', '..');

describe('expandScriptList', () => {
    it('expandScriptList_givenAGlob_expandsItSortedInItsOwnPosition', () => {
        // Arrange
        const tmpDir = fs.mkdtempSync(path.join(os.tmpdir(), 'concat-test-'));
        try {
            fs.mkdirSync(path.join(tmpDir, 'lib'));
            for (const name of ['b.js', 'a.js', 'c.test.js']) {
                fs.writeFileSync(path.join(tmpDir, 'lib', name), '');
            }

            // Act
            const files = expandScriptList(tmpDir, ['first.js', 'lib/!(*.test).js', 'last.js']);

            // Assert
            expect(files).toEqual(['first.js', 'lib/a.js', 'lib/b.js', 'last.js'].map(file => path.join(tmpDir, file)));
        } finally {
            fs.rmSync(tmpDir, {recursive: true, force: true});
        }
    });

    it('expandScriptList_givenPlainPaths_returnsThemUnsortedInGivenOrder', () => {
        const files = expandScriptList(rootDir, ['b.js', 'a.js']);

        expect(files).toEqual([path.join(rootDir, 'b.js'), path.join(rootDir, 'a.js')]);
    });
});

describe('buildLibBundle', () => {
    let tmpDir;

    beforeEach(() => {
        tmpDir = fs.mkdtempSync(path.join(os.tmpdir(), 'concat-test-'));
        fs.mkdirSync(path.join(tmpDir, 'resources/assets/lib/vendor'), {recursive: true});
        fs.writeFileSync(path.join(tmpDir, 'resources/assets/lib/vendor/b.js'), 'function vendorLibraryTwo(value) {\n    return value;\n}\n');
        fs.writeFileSync(path.join(tmpDir, 'resources/assets/lib/a.js'), 'var vendorLibraryOne = {answer: 42};\n');
    });

    afterEach(() => {
        fs.rmSync(tmpDir, {recursive: true, force: true});
    });

    it('buildLibBundle_givenVendoredScripts_concatenatesThemInPathOrder', () => {
        // Act
        buildLibBundle(tmpDir, 'test', false);

        // Assert
        const code = fs.readFileSync(path.join(tmpDir, 'public/js/lib-test.js'), 'utf8');
        expect(code).toBe('var vendorLibraryOne = {answer: 42};\n\nfunction vendorLibraryTwo(value) {\n    return value;\n}\n');
    });

    it('buildLibBundle_givenProductionFlag_minifiesAndKeepsTopLevelNames', () => {
        // Act
        buildLibBundle(tmpDir, 'test', true);

        // Assert
        const code = fs.readFileSync(path.join(tmpDir, 'public/js/lib-test.js'), 'utf8');
        expect(code).toContain('var vendorLibraryOne={answer:42};');
        expect(code).toContain('function vendorLibraryTwo(');
        expect(code).not.toContain('\n    ');
    });
});
