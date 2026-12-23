// @vitest-environment node
import fs from 'node:fs';
import {SourceMap} from 'node:module';
import os from 'node:os';
import path from 'node:path';
import {afterEach, beforeEach, describe, expect, it} from 'vitest';
import {buildAppBundle} from './app.mjs';
import {buildLibBundle} from './concat.mjs';
import {buildModuleBundle} from './modules.mjs';

const typescriptModule = marker => `interface Unused {
    value: string;
}

export function fail(value: string): never {
    throw new Error('${marker}' + (value as Unused['value']));
}
`;

// \u2028 and \r\n are line breaks to esbuild too
const vendorScript = marker => `// line one\r\n/* two\u2028three */\nfunction vendor_${marker}(value) {\n    throw new Error('${marker}' + value);\n}\n`;

const bundles = [
    {
        name: 'app',
        build: buildAppBundle,
        files: {
            'resources/assets/js/app.ts': "import {fail} from './first';\nimport {fail as failToo} from './second';\n\nObject.assign(window, {fail, failToo});\n",
            'resources/assets/js/first.ts': typescriptModule('marker-first'),
            'resources/assets/js/second.ts': typescriptModule('marker-second'),
        },
        markers: {'marker-first': 'resources/assets/js/first.ts', 'marker-second': 'resources/assets/js/second.ts'},
    },
    {
        name: 'custom-modules',
        build: buildModuleBundle,
        files: {
            'resources/assets/js/custom/modules.ts': "import {fail} from './first';\nimport {fail as failToo} from './nested/second';\n\nObject.assign(window, {fail, failToo});\n",
            'resources/assets/js/custom/first.ts': typescriptModule('marker-first'),
            'resources/assets/js/custom/nested/second.ts': typescriptModule('marker-second'),
        },
        markers: {'marker-first': 'resources/assets/js/custom/first.ts', 'marker-second': 'resources/assets/js/custom/nested/second.ts'},
    },
    {
        name: 'lib',
        build: buildLibBundle,
        files: {
            'resources/assets/lib/a/first.js': vendorScript('marker_first'),
            'resources/assets/lib/b/second.js': vendorScript('marker_second'),
            'resources/assets/lib/c/third.js': vendorScript('marker_third'),
        },
        markers: {
            marker_first: 'resources/assets/lib/a/first.js',
            marker_second: 'resources/assets/lib/b/second.js',
            marker_third: 'resources/assets/lib/c/third.js',
        },
    },
];

describe.each(bundles)('source map of the $name bundle', ({name, build, files, markers}) => {
    let rootDir;

    beforeEach(() => {
        rootDir = fs.mkdtempSync(path.join(os.tmpdir(), 'source-maps-test-'));
        for (const [file, content] of Object.entries(files)) {
            fs.mkdirSync(path.dirname(path.join(rootDir, file)), {recursive: true});
            fs.writeFileSync(path.join(rootDir, file), content);
        }
    });

    afterEach(() => {
        fs.rmSync(rootDir, {recursive: true, force: true});
    });

    it.each(Object.entries(markers))('build_givenProduction_mapsThePositionOf_%s_backToItsSource', (marker, file) => {
        // Act
        build(rootDir, 'test', true);

        // Assert
        const code = fs.readFileSync(path.join(rootDir, `public/js/${name}-test.js`), 'utf8');
        const map = JSON.parse(fs.readFileSync(path.join(rootDir, `sourcemaps/${name}-test.js.map`), 'utf8'));
        const generated = positionOf(code, new RegExp(`(?<=Error\\()["'\`]${marker}`));
        const original = positionOf(files[file], new RegExp(`(?<=Error\\()'${marker}`));
        expect(new SourceMap(map).findEntry(generated.line, generated.column)).toMatchObject({
            originalSource: file,
            originalLine: original.line,
            originalColumn: original.column,
        });
        expect(map.sourcesContent[map.sources.indexOf(file)]).toBe(files[file]);
    });

    it('build_givenProduction_keepsTheMapOutOfPublic', () => {
        // Act
        build(rootDir, 'test', true);

        // Assert
        expect(fs.readdirSync(path.join(rootDir, 'sourcemaps'))).toEqual([`${name}-test.js.map`]);
        expect(fs.readdirSync(path.join(rootDir, 'public'), {recursive: true}).sort()).toEqual(['js', path.join('js', `${name}-test.js`)]);
        expect(fs.readFileSync(path.join(rootDir, `public/js/${name}-test.js`), 'utf8')).not.toContain('sourceMappingURL');
    });

    it('build_givenDevelopment_writesNothingForTheUpload', () => {
        // Act
        build(rootDir, 'test', false);

        // Assert
        expect(fs.existsSync(path.join(rootDir, `public/js/${name}-test.js`))).toBe(true);
        expect(fs.existsSync(path.join(rootDir, 'sourcemaps'))).toBe(false);
    });
});

describe('buildAppBundle', () => {
    it('buildAppBundle_givenAVendorMapWithUrlSources_keepsTheUrls', () => {
        // Arrange
        const rootDir = fs.mkdtempSync(path.join(os.tmpdir(), 'source-maps-test-'));
        try {
            const vendorMap = {version: 3, sources: ['webpack:///src/vendor.ts'], sourcesContent: ['window.vendor = true;'], names: [], mappings: 'AAAA'};
            const inlineMap = Buffer.from(JSON.stringify(vendorMap)).toString('base64');
            fs.mkdirSync(path.join(rootDir, 'resources/assets/js'), {recursive: true});
            fs.writeFileSync(path.join(rootDir, 'resources/assets/js/app.ts'), "import './vendor.js';\n");
            fs.writeFileSync(
                path.join(rootDir, 'resources/assets/js/vendor.js'),
                `window.vendor=true;\n//# sourceMappingURL=data:application/json;base64,${inlineMap}\n`,
            );

            // Act
            buildAppBundle(rootDir, 'test', true);

            // Assert
            const map = JSON.parse(fs.readFileSync(path.join(rootDir, 'sourcemaps/app-test.js.map'), 'utf8'));
            expect(map.sources).toEqual(['webpack:///src/vendor.ts']);
        } finally {
            fs.rmSync(rootDir, {recursive: true, force: true});
        }
    });
});

/**
 * @param {string} text
 * @param {RegExp} pattern
 * @returns {{line: number, column: number}} Zero-based, with lines counted the way source maps count them.
 */
function positionOf(text, pattern) {
    const index = text.search(pattern);
    expect(index).toBeGreaterThan(-1);
    const lines = text.slice(0, index).split(/\r\n|[\n\r\u2028\u2029]/);

    return {line: lines.length - 1, column: lines.at(-1).length};
}
