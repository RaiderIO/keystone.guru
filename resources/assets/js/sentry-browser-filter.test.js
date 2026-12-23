import fs from 'node:fs';
import path from 'node:path';
import {beforeEach, describe, expect, it, vi} from 'vitest';

const views = path.resolve(import.meta.dirname, '../../views');
const REVISION = 'v16.12.0';
const ASSETS_ORIGIN = 'https://assets.example.com';

/** The compiled bundles layouts/app.blade.php loads, as file names of the given revision. */
const layoutBundles = (() => {
    const layout = fs.readFileSync(path.join(views, 'layouts/app.blade.php'), 'utf8');
    const scripts = layout.match(/<script\b[^>]*ksgCompiledAsset\(.*/g);
    const names = [...layout.matchAll(/<script src="\{\{ ksgCompiledAsset\(sprintf\('js\/([^']+)-%s\.js', (?:app\(\)->getLocale\(\), )?\$revision\)\)/g)]
        .map(match => match[1].replace('%s', 'en_US'));

    return {scripts, names};
})();

describe('beforeSend of the Sentry browser snippet', () => {
    let beforeSend;

    beforeEach(() => {
        beforeSend = initSnippet().beforeSend;
    });

    it('layout_givenItsScriptTags_namesEveryCompiledBundle', () => {
        // A bundle the pattern above cannot read would silently go untested
        expect(layoutBundles.names.length).toBeGreaterThan(0);
        expect(layoutBundles.names).toHaveLength(layoutBundles.scripts.length);
    });

    it.each(layoutBundles.names)('beforeSend_givenOnlyFramesInThe_%s_bundle_reportsTheError', name => {
        const event = errorEvent(`${ASSETS_ORIGIN}/compiled/${REVISION}/js/${name}-${REVISION}.js`);

        expect(beforeSend(event)).toBe(event);
    });

    it('beforeSend_givenACacheBuster_reportsTheError', () => {
        const event = errorEvent(`${window.location.origin}/js/app-${REVISION}.js?t=1766480000`);

        expect(beforeSend(event)).toBe(event);
    });

    it('beforeSend_givenAForeignFrameBelowOneOfOurs_reportsTheError', () => {
        const event = errorEvent('https://ads.example.net/ad.js', `${ASSETS_ORIGIN}/compiled/${REVISION}/js/app-${REVISION}.js`);

        expect(beforeSend(event)).toBe(event);
    });

    it.each([
        ['ABundleOfAnEarlierRelease', `${ASSETS_ORIGIN}/compiled/v16.11.0/js/app-v16.11.0.js`],
        ['AReleaseThatEndsLikeOurs', `${ASSETS_ORIGIN}/compiled/1${REVISION}/js/app-1${REVISION}.js`],
        ['OurBundleNameOnAForeignHost', `https://ads.example.net/js/app-${REVISION}.js`],
        ['AForeignHostThatStartsLikeOurs', `${ASSETS_ORIGIN}.example.net/js/app-${REVISION}.js`],
        ['OurBundleNameInAQueryString', `${ASSETS_ORIGIN}/loader.js?src=app-${REVISION}.js`],
        ['ABrowserExtension', `chrome-extension://abcdef/js/app-${REVISION}.js`],
        ['AnInlineScript', 'https://keystone.guru/routes/retail'],
        ['AFrameWithoutAFileName', undefined],
    ])('beforeSend_givenOnly%s_dropsTheError', (scenario, filename) => {
        expect(beforeSend(errorEvent(filename))).toBeNull();
    });

    it('beforeSend_givenAnErrorWithoutAStack_dropsTheError', () => {
        expect(beforeSend({exception: {values: [{type: 'Error', value: 'no stack'}]}})).toBeNull();
    });

    it('beforeSend_givenAPageStuckInALoop_reportsOnlyTheFirstFiveErrorsOfOurs', () => {
        // Arrange: errors that are not ours must not use up the limit
        const foreign = Array.from({length: 20}, () => errorEvent('https://ads.example.net/ad.js'));
        const ours = Array.from({length: 20}, () => errorEvent(`${ASSETS_ORIGIN}/compiled/${REVISION}/js/app-${REVISION}.js`));

        // Act
        const reported = [...foreign, ...ours].filter(event => beforeSend(event) !== null);

        // Assert
        expect(reported).toEqual(ours.slice(0, 5));
        expect(reported).toHaveLength(5);
    });
});

/**
 * Runs the inline script of the Sentry snippet and returns what it passes to Sentry.init().
 *
 * @returns {Object}
 */
function initSnippet() {
    const source = fs.readFileSync(path.join(views, 'common/thirdparty/sentry/browser.blade.php'), 'utf8')
        .match(/<script>\s*\((function \(config[\s\S]*\})\)\(@json/)[1]
        .replace(/<\?php[\s\S]*?\?>/g, '');
    const init = vi.fn();
    new Function('Sentry', 'correlationId', `return ${source};`)({init}, 'test-correlation-id')({}, [], REVISION, [ASSETS_ORIGIN, window.location.origin]);

    return init.mock.calls[0][0];
}

/**
 * @param {...string|undefined} filenames Outermost frame first.
 * @returns {Object}
 */
function errorEvent(...filenames) {
    return {exception: {values: [{type: 'Error', value: 'test', stacktrace: {frames: filenames.map(filename => ({filename}))}}]}};
}
