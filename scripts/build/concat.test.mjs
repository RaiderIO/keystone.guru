// @vitest-environment node
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import {describe, expect, it} from 'vitest';
import {expandScriptList, findModuleFiles} from './concat.mjs';
import {customScripts} from './custom-scripts-order.mjs';

const rootDir = path.resolve(import.meta.dirname, '..', '..');

describe('expandScriptList', () => {
    it('expandScriptList_givenCustomScripts_preservesHandOrderAndExpandsInlineGlob', () => {
        const files = expandScriptList(rootDir, customScripts);

        // Plain entries keep their hand-maintained position: precompiled handlebars first,
        // then the input players
        expect(files[0]).toBe(path.join(rootDir, 'resources/assets/js/handlebars.js'));
        expect(files[1]).toBe(path.join(rootDir, 'resources/assets/js/custom/input/usermousepositionplayer.js'));

        // The inline glob expands to actual files in its own position: after the explicit entries
        // before it, before the explicit entries after it
        const globIndex = customScripts.findIndex(entry => entry.includes('*'));
        const entriesAfterGlob = customScripts.length - globIndex - 1;
        const inlineFiles = files.slice(globIndex, files.length - entriesAfterGlob);
        expect(files.slice(files.length - entriesAfterGlob))
            .toEqual(customScripts.slice(globIndex + 1).map(entry => path.join(rootDir, entry)));
        expect(inlineFiles.length).toBeGreaterThan(100);
        expect(inlineFiles.every(file => /custom[\/\\]inline[\/\\].+[\/\\].+\.js$/.test(file))).toBe(true);
        // The colocated vitest files must stay out of the bundle - they call describe() at load time
        expect(inlineFiles.filter(file => file.endsWith('.test.js'))).toEqual([]);

        // Deterministic (sorted) glob expansion so builds are reproducible
        expect(inlineFiles).toEqual([...inlineFiles].sort());
    });

    it('expandScriptList_givenCustomScripts_loadsInlineRegistryAfterEveryInlineClassAndWindowExportsLast', () => {
        const files = expandScriptList(rootDir, customScripts);

        const registryIndex = files.indexOf(path.join(rootDir, 'resources/assets/js/custom/inline/inlineregistry.js'));
        const lastInlineClassIndex = files.findLastIndex(file => /custom[\/\\]inline[\/\\].+[\/\\].+\.js$/.test(file));

        expect(lastInlineClassIndex).toBeGreaterThan(0);
        expect(registryIndex).toBeGreaterThan(lastInlineClassIndex);
        expect(files.at(-1)).toBe(path.join(rootDir, 'resources/assets/js/custom/windowexports.js'));
    });

    it('expandScriptList_givenCustomScripts_everyCheckedInFileExistsOnDisk', () => {
        // handlebars.js is gitignored and written by the handlebars build step, so it is absent on a fresh checkout
        const generated = path.join(rootDir, 'resources/assets/js/handlebars.js');
        const missing = expandScriptList(rootDir, customScripts)
            .filter(file => file !== generated && !fs.existsSync(file));

        expect(missing).toEqual([]);
    });

    it('expandScriptList_givenPlainPaths_returnsThemUnsortedInGivenOrder', () => {
        const files = expandScriptList(rootDir, ['b.js', 'a.js']);

        expect(files).toEqual([path.join(rootDir, 'b.js'), path.join(rootDir, 'a.js')]);
    });
});

describe('findModuleFiles', () => {
    it('findModuleFiles_givenScriptsAndModules_returnsOnlyTheModules', () => {
        // Arrange
        const tmpDir = fs.mkdtempSync(path.join(os.tmpdir(), 'concat-test-'));
        try {
            const script = path.join(tmpDir, 'script.js');
            const exporting = path.join(tmpDir, 'exporting.js');
            const importing = path.join(tmpDir, 'importing.js');
            fs.writeFileSync(script, 'function exportData() {\n    // export later\n    return import(\'./x.js\');\n}\n');
            fs.writeFileSync(exporting, 'export function a() {}\n');
            fs.writeFileSync(importing, 'import {a} from \'./exporting.js\';\na();\n');

            // Act
            const result = findModuleFiles([script, exporting, importing, path.join(tmpDir, 'missing.js')]);

            // Assert
            expect(result).toEqual([exporting, importing]);
        } finally {
            fs.rmSync(tmpDir, {recursive: true, force: true});
        }
    });

    it('findModuleFiles_givenCustomScripts_returnsNone', () => {
        // Act
        const result = findModuleFiles(expandScriptList(rootDir, customScripts));

        // Assert
        expect(result.map(file => path.relative(rootDir, file))).toEqual([]);
    });
});
