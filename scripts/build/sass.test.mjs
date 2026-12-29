// @vitest-environment node
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import {fileURLToPath, pathToFileURL} from 'node:url';
import {afterAll, afterEach, beforeAll, beforeEach, describe, expect, it} from 'vitest';
import {THEMES, buildSassBundles, createSassImporter, hoistPlainCssImports, normalizeUrl, rewritePlainCssImports, scopeThemeRootSelectors} from './sass.mjs';

const rootDir = path.resolve(import.meta.dirname, '..', '..');

describe('normalizeUrl', () => {
    it('normalizeUrl_givenTrailingSlash_stripsIt', () => {
        expect(normalizeUrl('https://assets.keystone.guru/')).toBe('https://assets.keystone.guru');
    });

    it('normalizeUrl_givenMultipleTrailingSlashes_stripsThemAll', () => {
        expect(normalizeUrl('https://assets.keystone.guru///')).toBe('https://assets.keystone.guru');
    });

    it('normalizeUrl_givenNoTrailingSlash_leavesItUnchanged', () => {
        expect(normalizeUrl('https://assets.keystone.guru')).toBe('https://assets.keystone.guru');
    });

    it('normalizeUrl_givenUndefined_returnsEmptyString', () => {
        expect(normalizeUrl(undefined)).toBe('');
    });
});

describe('rewritePlainCssImports', () => {
    it('rewritePlainCssImports_givenCssExtensionImport_stripsTheExtension', () => {
        expect(rewritePlainCssImports('@import "~leaflet/dist/leaflet.css";'))
            .toBe('@import "~leaflet/dist/leaflet";');
        expect(rewritePlainCssImports("@import '~datatables.net-dt/css/dataTables.dataTables.min.css';"))
            .toBe("@import '~datatables.net-dt/css/dataTables.dataTables.min';");
    });

    it('rewritePlainCssImports_givenRemoteOrUrlImport_leavesItAlone', () => {
        expect(rewritePlainCssImports('@import "https://example.com/font.css";'))
            .toBe('@import "https://example.com/font.css";');
        expect(rewritePlainCssImports('@import "http://example.com/font.css";'))
            .toBe('@import "http://example.com/font.css";');
        expect(rewritePlainCssImports('@import "//example.com/font.css";'))
            .toBe('@import "//example.com/font.css";');
        expect(rewritePlainCssImports('@import url("fonts.css");'))
            .toBe('@import url("fonts.css");');
    });

    it('rewritePlainCssImports_givenNonImportLines_leavesThemAlone', () => {
        const scss = '.icon { background: url("sprite.css"); } // not an @import\n@import "noty";';

        expect(rewritePlainCssImports(scss)).toBe(scss);
    });
});

describe('hoistPlainCssImports', () => {
    it('hoistPlainCssImports_givenNestedImport_hoistsItAboveRulesKeepingCharsetFirst', () => {
        const css = '@charset "UTF-8";\n.darkly {\n  @import url(https://fonts.example/css2?family=Lato;700);\n}\n.other { color: red; }';

        const result = hoistPlainCssImports(css);

        expect(result.startsWith('@charset "UTF-8";\n@import url(https://fonts.example/css2?family=Lato;700);\n')).toBe(true);
        expect(result.indexOf('@import')).toBeLessThan(result.indexOf('.darkly'));
    });

    it('hoistPlainCssImports_givenDuplicateImports_deduplicatesThem', () => {
        const css = '.a { @import "https://fonts.example/lato.css"; }\n.b { @import "https://fonts.example/lato.css"; }';

        const result = hoistPlainCssImports(css);

        expect(result.match(/@import/g)).toHaveLength(1);
    });

    it('hoistPlainCssImports_givenNoImports_returnsCssUnchanged', () => {
        const css = '.a { color: red; }';

        expect(hoistPlainCssImports(css)).toBe(css);
    });
});

describe('scopeThemeRootSelectors', () => {
    it('scopeThemeRootSelectors_givenThemeScopedRoot_rewritesItToRootDotTheme', () => {
        const css = '.darkly :root {\n  --bs-blue: #375a7f;\n}';

        expect(scopeThemeRootSelectors(css)).toBe(':root.darkly {\n  --bs-blue: #375a7f;\n}');
    });

    it('scopeThemeRootSelectors_givenRootInAnyGroupPosition_rewritesOnlyThatSelector', () => {
        const first  = '.vapor :root, .vapor [data-bs-theme=light] {\n  color-scheme: dark;\n}';
        const second = '[data-bs-theme=light], .lux :root {\n  color: red;\n}';

        expect(scopeThemeRootSelectors(first)).toBe(':root.vapor, .vapor [data-bs-theme=light] {\n  color-scheme: dark;\n}');
        expect(scopeThemeRootSelectors(second)).toBe('[data-bs-theme=light], :root.lux {\n  color: red;\n}');
    });

    it('scopeThemeRootSelectors_givenPlainRootOrLongerSelector_leavesItAlone', () => {
        const plainRoot = ':root {\n  --bs-blue: #375a7f;\n}';
        const nested    = '.darkly .card :root {\n  color: red;\n}';
        const descendant = '.darkly :root .card {\n  color: red;\n}';

        expect(scopeThemeRootSelectors(plainRoot)).toBe(plainRoot);
        expect(scopeThemeRootSelectors(nested)).toBe(nested);
        expect(scopeThemeRootSelectors(descendant)).toBe(descendant);
    });
});

describe('createSassImporter', () => {
    const importer = createSassImporter(rootDir);

    it('canonicalize_givenTildeUrl_resolvesIntoNodeModules', () => {
        const url = importer.canonicalize('~bootstrap/scss/bootstrap');

        expect(url).not.toBeNull();
        expect(fileURLToPath(url)).toBe(path.join(rootDir, 'node_modules', 'bootstrap', 'scss', 'bootstrap.scss'));
    });

    // app.scss has used the tilde form everywhere since #3595 dropped lightslider, its last bare
    // import - so this is now the only thing keeping the bare-specifier branch honest.
    it('canonicalize_givenBarePackageUrl_resolvesIntoNodeModules', () => {
        const url = importer.canonicalize('nouislider/dist/nouislider');

        expect(url).not.toBeNull();
        expect(fileURLToPath(url)).toBe(path.join(rootDir, 'node_modules', 'nouislider', 'dist', 'nouislider.css'));
    });

    it('canonicalize_givenFileUrlToPartial_resolvesTheUnderscorePartial', () => {
        const url = importer.canonicalize(pathToFileURL(path.join(rootDir, 'resources/assets/sass/variables')).href);

        expect(url).not.toBeNull();
        expect(fileURLToPath(url)).toBe(path.join(rootDir, 'resources', 'assets', 'sass', '_variables.scss'));
    });

    it('canonicalize_givenUnresolvableUrl_returnsNull', () => {
        expect(importer.canonicalize('~does-not-exist/nope')).toBeNull();
    });

    it('load_givenCssFile_returnsCssSyntaxWithoutRewriting', () => {
        const cssUrl = importer.canonicalize('~leaflet/dist/leaflet');

        const result = importer.load(cssUrl);

        expect(result.syntax).toBe('css');
        expect(result.contents).toContain('.leaflet-container');
    });

    it('load_givenScssFile_rewritesNestedCssExtensionImports', () => {
        const scssUrl = importer.canonicalize(pathToFileURL(path.join(rootDir, 'resources/assets/sass/app.scss')).href);

        const result = importer.load(scssUrl);

        expect(result.syntax).toBe('scss');
        expect(result.contents).toContain('@import "~leaflet/dist/leaflet";');
        expect(result.contents).not.toContain('leaflet.css');
    });
});

describe('createSassImporter against a scratch node_modules', () => {
    let scratchRoot;
    let scratchImporter;

    /**
     * @param {string} relativePath
     * @param {string} contents
     */
    function writeScratchFile(relativePath, contents) {
        const filePath = path.join(scratchRoot, relativePath);
        fs.mkdirSync(path.dirname(filePath), {recursive: true});
        fs.writeFileSync(filePath, contents);
    }

    beforeEach(() => {
        scratchRoot = fs.mkdtempSync(path.join(os.tmpdir(), 'ksg-sass-'));
        scratchImporter = createSassImporter(scratchRoot);
    });

    afterEach(() => {
        fs.rmSync(scratchRoot, {recursive: true, force: true});
    });

    it('canonicalize_givenDirectoryWithAnIndexPartial_resolvesTheIndex', () => {
        writeScratchFile('node_modules/pkg/scss/_index.scss', '$a: 1;');

        const url = scratchImporter.canonicalize('~pkg/scss');

        expect(fileURLToPath(url)).toBe(path.join(scratchRoot, 'node_modules', 'pkg', 'scss', '_index.scss'));
    });

    it('canonicalize_givenFullAndPartialCandidates_prefersTheFullFile', () => {
        writeScratchFile('node_modules/pkg/_mixins.scss', '$partial: 1;');
        writeScratchFile('node_modules/pkg/mixins.scss', '$full: 1;');

        const url = scratchImporter.canonicalize('~pkg/mixins');

        expect(fileURLToPath(url)).toBe(path.join(scratchRoot, 'node_modules', 'pkg', 'mixins.scss'));
    });

    it('canonicalize_givenDirectoryNamedLikeAStylesheet_returnsNull', () => {
        fs.mkdirSync(path.join(scratchRoot, 'node_modules', 'pkg', 'theme.scss'), {recursive: true});

        expect(scratchImporter.canonicalize('~pkg/theme.scss')).toBeNull();
    });

    it('load_givenSassFile_returnsIndentedSyntax', () => {
        writeScratchFile('node_modules/pkg/_grid.sass', '.grid\n  display: grid\n');

        const result = scratchImporter.load(scratchImporter.canonicalize('~pkg/grid'));

        expect(result.syntax).toBe('indented');
        expect(result.contents).toBe('.grid\n  display: grid\n');
    });

    it('load_givenCssFileWithACssImport_returnsItUnrewritten', () => {
        writeScratchFile('node_modules/pkg/dist/pkg.css', '@import "other.css";\n.pkg { color: red; }');

        const result = scratchImporter.load(scratchImporter.canonicalize('~pkg/dist/pkg'));

        expect(result.syntax).toBe('css');
        expect(result.contents).toBe('@import "other.css";\n.pkg { color: red; }');
    });
});

describe('buildSassBundles', () => {
    let scratchRoot;

    /**
     * @param {string} name
     * @returns {string}
     */
    function readBundle(name) {
        return fs.readFileSync(path.join(scratchRoot, 'public', 'css', `${name}-test.css`), 'utf8');
    }

    // The real stylesheets, with the output in a scratch directory
    beforeAll(() => {
        scratchRoot = fs.mkdtempSync(path.join(os.tmpdir(), 'ksg-sass-build-'));
        fs.symlinkSync(path.join(rootDir, 'node_modules'), path.join(scratchRoot, 'node_modules'));
        fs.symlinkSync(path.join(rootDir, 'resources'), path.join(scratchRoot, 'resources'));

        buildSassBundles(scratchRoot, 'test', true);
    }, 60000);

    afterAll(() => {
        fs.rmSync(scratchRoot, {recursive: true, force: true});
    });

    it.each(THEMES)('buildSassBundles_given%sTheme_writesItsBootstrapWithoutTheOtherThemes', theme => {
        const css = readBundle(`bootstrap-${theme}`);

        expect(css).toContain(`.${theme} .btn-primary{`);
        expect(css).toMatch(new RegExp(`:root\\.${theme}[,{][^}]*--bs-body-bg:`));
        for (const otherTheme of THEMES.filter(name => name !== theme)) {
            expect(css).not.toMatch(new RegExp(`\\.${otherTheme}(?![\\w-])`));
        }
    });

    it('buildSassBundles_givenTheSharedStylesheet_holdsTheVendorStylesAndNoTheme', () => {
        const css = readBundle('app');

        expect(css).toContain('.leaflet-container');
        expect(css).not.toMatch(new RegExp(`\\.(${THEMES.join('|')})(?![\\w-])`));
        expect(css).not.toContain('.btn-primary{');
    });
});
