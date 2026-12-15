// @vitest-environment node
import fs from 'node:fs';
import path from 'node:path';
import {describe, expect, it} from 'vitest';
import {expandScriptList} from './concat.mjs';
import {customScripts} from './custom-scripts-order.mjs';

const rootDir = path.resolve(import.meta.dirname, '..', '..');

describe('expandScriptList', () => {
    it('expandScriptList_givenCustomScripts_preservesHandOrderAndExpandsInlineGlob', () => {
        const files = expandScriptList(rootDir, customScripts);

        // Plain entries keep their hand-maintained position: precompiled handlebars first,
        // then the no-dependency utilities
        expect(files[0]).toBe(path.join(rootDir, 'resources/assets/js/handlebars.js'));
        expect(files[1]).toBe(path.join(rootDir, 'resources/assets/js/custom/colorutil.js'));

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
