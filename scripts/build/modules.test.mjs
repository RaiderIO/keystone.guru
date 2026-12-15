// @vitest-environment node
import fs from 'node:fs';
import path from 'node:path';
import {buildSync} from 'esbuild';
import fg from 'fast-glob';
import {describe, expect, it} from 'vitest';
import {findModuleFiles} from './concat.mjs';
import {assertCustomInputsOnly, moduleBundleOptions} from './modules.mjs';

const rootDir = path.resolve(import.meta.dirname, '..', '..');

describe('moduleBundleOptions', () => {
    it('moduleBundleOptions_givenRepository_bundlesOnlyCustomFilesIntoAnIifeScript', () => {
        // Act
        const result = buildSync({...moduleBundleOptions(rootDir, 'test', true), write: false});

        // Assert
        expect(result.errors).toEqual([]);
        expect(result.outputFiles.map(file => file.path)).toEqual([path.join(rootDir, 'public', 'js', 'custom-modules-test.js')]);
        expect(result.outputFiles[0].text).not.toMatch(/^\s*(?:import|export)\b/m);
        expect(() => assertCustomInputsOnly(result.metafile)).not.toThrow();
    });
});

describe('custom/ modules', () => {
    const legacyGlobalsFile = 'resources/assets/js/custom/legacyglobals.js';
    const declarationsFile = 'resources/assets/js/types/legacy-globals.d.ts';

    /**
     * @param {string} file Relative to the repository root.
     * @returns {string[]}
     */
    function exportedNames(file) {
        const source = fs.readFileSync(path.join(rootDir, file), 'utf8');

        return [...source.matchAll(/^export\s+(?:async\s+)?(?:class|function\*?|const|let)\s+([A-Za-z_$][\w$]*)/gm)].map(match => match[1]);
    }

    it('customModules_givenRepository_areAllReachedFromTheBundleEntry', () => {
        // Arrange
        const customFiles = fg.sync('resources/assets/js/custom/**/*.js', {cwd: rootDir, ignore: ['**/*.test.js'], absolute: true});
        const moduleFiles = findModuleFiles(customFiles).map(file => path.relative(rootDir, file));

        // Act
        const result = buildSync({...moduleBundleOptions(rootDir, 'test', false), write: false});

        // Assert
        expect(moduleFiles.length).toBeGreaterThan(0);
        expect(moduleFiles.filter(file => !(file in result.metafile.inputs))).toEqual([]);
    });

    it('legacyGlobalsDeclarations_givenRepository_declareEveryNameLegacyGlobalsPutsOnWindow', () => {
        // Arrange
        const legacyGlobals = fs.readFileSync(path.join(rootDir, legacyGlobalsFile), 'utf8');
        const declarations = fs.readFileSync(path.join(rootDir, declarationsFile), 'utf8');
        const assignedModules = [...legacyGlobals.matchAll(/^import \* as \w+ from '\.\/([^']+)';$/gm)]
            .map(match => `resources/assets/js/custom/${match[1]}`);

        // Act
        const declaredModules = [...declarations.matchAll(/^import type \* as \w+ from '\.\.\/custom\/([^']+)';$/gm)]
            .map(match => `resources/assets/js/custom/${match[1]}`);
        const declaredNames = [...declarations.matchAll(/^\s+var ([A-Za-z_$][\w$]*):/gm)].map(match => match[1]);

        // Assert
        expect(assignedModules.length).toBeGreaterThan(0);
        expect(declaredModules.sort()).toEqual([...assignedModules].sort());
        expect(declaredNames.sort()).toEqual(assignedModules.flatMap(exportedNames).sort());
    });

    it('legacyGlobals_givenRepository_assignsEveryImportedModuleToGlobalThis', () => {
        // Arrange
        const legacyGlobals = fs.readFileSync(path.join(rootDir, legacyGlobalsFile), 'utf8');
        const importedNamespaces = [...legacyGlobals.matchAll(/^import \* as (\w+) from '[^']+';$/gm)].map(match => match[1]);

        // Act
        const assignment = legacyGlobals.match(/^Object\.assign\(\s*globalThis,([^)]*)\);/m);
        const assignedNamespaces = assignment[1].split(',').map(name => name.trim()).filter(Boolean);

        // Assert
        expect(importedNamespaces.length).toBeGreaterThan(0);
        expect([...assignedNamespaces].sort()).toEqual([...importedNamespaces].sort());
    });
});

describe('assertCustomInputsOnly', () => {
    it('assertCustomInputsOnly_givenOnlyCustomInputs_passes', () => {
        // Arrange
        const metafile = {inputs: {'resources/assets/js/custom/modules.js': {}, 'resources/assets/js/custom/util.js': {}}, outputs: {}};

        // Act + Assert
        expect(() => assertCustomInputsOnly(metafile)).not.toThrow();
    });

    it('assertCustomInputsOnly_givenAVendorInput_throws', () => {
        // Arrange
        const metafile = {inputs: {'resources/assets/js/custom/modules.js': {}, 'node_modules/jquery/dist/jquery.js': {}}, outputs: {}};

        // Act + Assert
        expect(() => assertCustomInputsOnly(metafile)).toThrow(/node_modules\/jquery\/dist\/jquery\.js/);
    });
});
