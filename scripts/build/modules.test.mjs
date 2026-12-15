// @vitest-environment node
import path from 'node:path';
import {buildSync} from 'esbuild';
import {describe, expect, it} from 'vitest';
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
