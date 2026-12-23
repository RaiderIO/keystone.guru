// @vitest-environment node
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import {afterEach, beforeEach, describe, expect, it} from 'vitest';
import {injectDebugIds} from './inject-debug-ids.mjs';

const DEBUG_ID = '250002d5-39ed-5601-96f6-fd25cc1bb537';
const BUNDLES = {'app-v1.js': 'window.app=1;\n', 'lib-v1.js': 'window.lib=1;\n'};
const UNMAPPED_BUNDLE = {'lang-en_US-v1.js': 'window.lang=1;\n'};

describe('injectDebugIds', () => {
    let rootDir;

    beforeEach(() => {
        rootDir = fs.mkdtempSync(path.join(os.tmpdir(), 'inject-debug-ids-test-'));
        fs.mkdirSync(path.join(rootDir, 'public/js'), {recursive: true});
        fs.mkdirSync(path.join(rootDir, 'sourcemaps'));
        for (const [bundle, code] of Object.entries({...BUNDLES, ...UNMAPPED_BUNDLE})) {
            fs.writeFileSync(path.join(rootDir, 'public/js', bundle), code);
        }
        for (const bundle of Object.keys(BUNDLES)) {
            fs.writeFileSync(path.join(rootDir, 'sourcemaps', `${bundle}.map`), JSON.stringify({version: 3, sources: [], mappings: ''}));
        }
    });

    afterEach(() => {
        fs.rmSync(rootDir, {recursive: true, force: true});
    });

    it('injectDebugIds_givenMappedBundles_servesExactlyWhatIsUploaded', () => {
        // Act
        const injected = injectDebugIds(rootDir, fakeSentryCli('`\\n!function(){}();\\n${code}\\n//# debugId=${id}\\n`', 'id'));

        // Assert
        expect(injected).toEqual(Object.keys(BUNDLES));
        for (const [bundle, code] of Object.entries(BUNDLES)) {
            expect(publicBundles()[bundle]).toBe(`\n!function(){}();\n${code}\n//# debugId=${DEBUG_ID}\n`);
            expect(fs.readFileSync(path.join(rootDir, 'sourcemaps', bundle), 'utf8')).toBe(publicBundles()[bundle]);
        }
        expect(publicBundles()).toMatchObject(UNMAPPED_BUNDLE);
        expect(fs.readdirSync(path.join(rootDir, 'sourcemaps')).sort()).toEqual(['app-v1.js', 'app-v1.js.map', 'lib-v1.js', 'lib-v1.js.map']);
    });

    it.each([
        ['AFailingSentryCli', {
            code: '`${code}//# debugId=${id}\\n`',
            mapId: 'id',
            exitCode: 1,
            message: /Command failed/,
        }],
        ['AChangedBundle', {
            code: 'bundle.startsWith("lib") ? `window.broken=1;\\n//# debugId=${id}\\n` : `${code}//# debugId=${id}\\n`',
            mapId: 'id',
            exitCode: 0,
            message: 'lib-v1.js: sentry-cli changed more than it added',
        }],
        ['AMapWithAnotherDebugId', {
            code: '`${code}//# debugId=${id}\\n`',
            mapId: 'bundle.startsWith("lib") ? "00000000-0000-0000-0000-000000000000" : id',
            exitCode: 0,
            message: 'lib-v1.js: the bundle and its source map do not carry the same debug ID',
        }],
        ['ABundleWithoutADebugId', {
            code: 'code',
            mapId: 'undefined',
            exitCode: 0,
            message: 'app-v1.js: the bundle and its source map do not carry the same debug ID',
        }],
    ])('injectDebugIds_given%s_throwsAndLeavesTheBundlesUntouched', (scenario, {code, mapId, exitCode, message}) => {
        // Act
        const act = () => injectDebugIds(rootDir, fakeSentryCli(code, mapId, exitCode));

        // Assert
        expect(act).toThrow(message);
        expect(publicBundles()).toEqual({...BUNDLES, ...UNMAPPED_BUNDLE});
    });

    it('injectDebugIds_givenNoSourceMaps_throws', () => {
        // Arrange
        for (const bundle of Object.keys(BUNDLES)) {
            fs.rmSync(path.join(rootDir, 'sourcemaps', `${bundle}.map`));
        }

        // Act & Assert
        expect(() => injectDebugIds(rootDir, fakeSentryCli('code', 'id'))).toThrow('No source maps');
    });

    /**
     * @param {string} code Expression for the injected bundle, with `code`, `bundle` and `id` in scope.
     * @param {string} mapId Expression for the debug ID in the map, with `bundle` and `id` in scope.
     * @param {number} exitCode
     * @returns {string} The path of an executable that handles `sourcemaps inject <dir>` this way.
     */
    function fakeSentryCli(code, mapId, exitCode = 0) {
        const file = path.join(rootDir, 'sentry-cli.cjs');
        fs.writeFileSync(file, `#!${process.execPath}
const fs = require('node:fs');
const path = require('node:path');
const [command, subcommand, dir] = process.argv.slice(2);
if (command !== 'sourcemaps' || subcommand !== 'inject') throw new Error('unexpected command');
const id = '${DEBUG_ID}';
for (const bundle of fs.readdirSync(dir).filter(file => file.endsWith('.js'))) {
    const file = path.join(dir, bundle);
    const code = fs.readFileSync(file, 'utf8');
    fs.writeFileSync(file, ${code});
    const map = JSON.parse(fs.readFileSync(file + '.map', 'utf8'));
    fs.writeFileSync(file + '.map', JSON.stringify({...map, debugId: ${mapId}}));
}
process.exit(${exitCode});
`, {mode: 0o755});

        return file;
    }

    /**
     * @returns {Object<string, string>}
     */
    function publicBundles() {
        const dir = path.join(rootDir, 'public/js');

        return Object.fromEntries(fs.readdirSync(dir).map(file => [file, fs.readFileSync(path.join(dir, file), 'utf8')]));
    }
});
