const {
    resolveConsoleArg,
    formatConsoleMessage,
    createDiagnosticsCollector,
    wireDiagnostics,
    launchBrowser,
    loadUntilFinished,
    renderWithinDeadline,
} = require('./route_thumbnail');

/**
 * Puppeteer's real JSHandle#evaluate() runs a function inside the browser page and returns its
 * result. These fakes stand in for that: `resolveValue` is what the in-page function would see as
 * its argument, so passing a real Error mirrors an in-page `console.error(someError)`.
 */
function fakeArg(resolveValue) {
    return {evaluate: async (fn) => fn(resolveValue)};
}

function fakeThrowingArg() {
    return {evaluate: async () => { throw new Error('detached handle'); }};
}

function fakeMessage(type, args, text) {
    return {type: () => type, args: () => args, text: () => text};
}

describe('resolveConsoleArg', () => {
    it('resolveConsoleArg_givenErrorValue_returnsStack', async () => {
        const error = new Error('boom');

        const result = await resolveConsoleArg(fakeArg(error));

        expect(result).toBe(error.stack);
    });

    it('resolveConsoleArg_givenErrorValueWithoutStack_fallsBackToNameAndMessage', async () => {
        const error = new Error('boom');
        error.stack = undefined;

        const result = await resolveConsoleArg(fakeArg(error));

        expect(result).toBe('Error: boom');
    });

    it('resolveConsoleArg_givenStringValue_returnsItUnchanged', async () => {
        const result = await resolveConsoleArg(fakeArg('plain string'));

        expect(result).toBe('plain string');
    });

    it('resolveConsoleArg_givenPlainObjectValue_returnsJsonEncodedValue', async () => {
        const result = await resolveConsoleArg(fakeArg({killZoneId: 5}));

        expect(result).toBe('{"killZoneId":5}');
    });

    it('resolveConsoleArg_givenUnresolvableHandle_returnsNull', async () => {
        const result = await resolveConsoleArg(fakeThrowingArg());

        expect(result).toBeNull();
    });

    it('resolveConsoleArg_givenUndefinedValue_returnsNullInsteadOfSilentlyDroppingIt', async () => {
        // JSON.stringify(undefined) === undefined (not a string) - the bug this guards against is
        // treating that as a resolved value, which formatConsoleMessage() would then join() into an
        // empty string instead of falling back to text() for the whole message.
        const result = await resolveConsoleArg(fakeArg(undefined));

        expect(result).toBeNull();
    });
});

describe('formatConsoleMessage', () => {
    it('formatConsoleMessage_givenNoArgs_usesText', async () => {
        const message = fakeMessage('log', [], 'hello');

        const result = await formatConsoleMessage(message);

        expect(result).toBe('CONSOLE LOG hello');
    });

    it('formatConsoleMessage_givenLoggedError_includesFullStackInsteadOfOnlyItsFirstLine', async () => {
        const error = new Error('killzone enemy group missing');
        // text() would only carry the first line of this ("Error: killzone enemy group missing"),
        // not the frame that identifies which console.error(e) call site actually threw.
        const message = fakeMessage('error', [fakeArg(error)], 'Error: killzone enemy group missing');

        const result = await formatConsoleMessage(message);

        expect(result).toBe(`CONSOLE ERR ${error.stack}`);
        expect(result).toContain('route_thumbnail.test.js');
    });

    it('formatConsoleMessage_givenPrefixStringAndError_resolvesBothArgs', async () => {
        const error = new Error('boom');
        const message = fakeMessage('error', [fakeArg('Unable to create offset for pack'), fakeArg(error)], 'irrelevant');

        const result = await formatConsoleMessage(message);

        expect(result).toBe(`CONSOLE ERR Unable to create offset for pack ${error.stack}`);
    });

    it('formatConsoleMessage_givenUnresolvableArg_fallsBackToText', async () => {
        const message = fakeMessage('error', [fakeThrowingArg()], 'fallback text');

        const result = await formatConsoleMessage(message);

        expect(result).toBe('CONSOLE ERR fallback text');
    });
});

describe('launchBrowser', () => {
    it('launchBrowser_givenSuccessfulLaunch_returnsTheBrowserWithoutLogging', async () => {
        const consoleErrorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
        const browser = {};
        const fakePuppeteer = {launch: vi.fn(async () => browser)};

        const result = await launchBrowser(fakePuppeteer);

        expect(result).toBe(browser);
        expect(fakePuppeteer.launch).toHaveBeenCalledWith({headless: true, args: ['--no-sandbox']});
        expect(consoleErrorSpy).not.toHaveBeenCalled();
    });

    it('launchBrowser_givenChromeVersionMismatch_logsTheDriftCauseAndRethrows', async () => {
        const consoleErrorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
        const error = new Error('Could not find Chrome (ver. 151.0.7922.47).');
        const fakePuppeteer = {launch: async () => { throw error; }};

        await expect(launchBrowser(fakePuppeteer)).rejects.toBe(error);
        expect(consoleErrorSpy).toHaveBeenCalledTimes(1);
        expect(consoleErrorSpy.mock.calls[0][0]).toContain('#4012');
    });

    it('launchBrowser_givenUnrelatedLaunchFailure_rethrowsWithoutLogging', async () => {
        const consoleErrorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
        const error = new Error('spawn ENOMEM');
        const fakePuppeteer = {launch: async () => { throw error; }};

        await expect(launchBrowser(fakePuppeteer)).rejects.toBe(error);
        expect(consoleErrorSpy).not.toHaveBeenCalled();
    });
});

describe('createDiagnosticsCollector', () => {
    it('recordDiagnostic_givenLinesBelowTheCap_recordsThemAndReturnsTheirIndex', () => {
        const collector = createDiagnosticsCollector();

        expect(collector.recordDiagnostic('first')).toBe(0);
        expect(collector.recordDiagnostic('second')).toBe(1);

        expect(collector.diagnostics).toEqual(['first', 'second']);
    });

    it('recordDiagnostic_givenLinesPastTheCap_recordsOneSuppressionNoticeAndReturnsMinusOne', () => {
        const collector = createDiagnosticsCollector();
        for (let i = 0; i < 200; i++) {
            collector.recordDiagnostic(`line ${i}`);
        }

        const firstOverflow = collector.recordDiagnostic('line 200');
        const secondOverflow = collector.recordDiagnostic('line 201');

        expect(firstOverflow).toBe(-1);
        expect(secondOverflow).toBe(-1);
        expect(collector.diagnostics).toHaveLength(201);
        expect(collector.diagnostics[199]).toBe('line 199');
        expect(collector.diagnostics[200]).toBe('... further browser events suppressed after 200 entries');
    });
});

/**
 * A minimal stand-in for Puppeteer's Page: just enough .on()/.emit() to let a test fire the same
 * events wireDiagnostics() would see, without a real browser.
 */
function fakePage() {
    const handlers = {};
    const page = {
        on(event, handler) {
            handlers[event] = handler;

            return page;
        },
        emit(event, arg) {
            handlers[event](arg);
        },
    };

    return page;
}

/** A console argument whose resolution is deferred until `resolve()` is called. */
function fakeDeferredArg() {
    let resolveDeferred;
    const deferred = new Promise(resolve => {
        resolveDeferred = resolve;
    });

    return {
        arg: {evaluate: async (fn) => fn(await deferred)},
        resolve: resolveDeferred,
    };
}

describe('wireDiagnostics', () => {
    it('wireDiagnostics_givenConsoleMessagesThatResolveOutOfOrder_keepsThemInEmissionOrder', async () => {
        const page = fakePage();
        const collector = createDiagnosticsCollector();
        const pending = wireDiagnostics(page, collector);

        const first = fakeDeferredArg();
        const second = fakeDeferredArg();

        // Emitted in this order - "first" is logged before "second" - but "second" resolves first,
        // simulating a fast console.log racing ahead of a slower console.error(e) that was logged
        // earlier. Without the reserved-slot fix, "second" would land at diagnostics[0].
        page.emit('console', fakeMessage('log', [first.arg], 'irrelevant'));
        page.emit('console', fakeMessage('log', [second.arg], 'irrelevant'));

        second.resolve('second message');
        await Promise.resolve();
        first.resolve('first message');
        await Promise.all(pending);

        expect(collector.diagnostics).toEqual(['CONSOLE LOG first message', 'CONSOLE LOG second message']);
    });

    it('wireDiagnostics_givenPageerrorWithoutStack_recordsItsMessage', () => {
        const page = fakePage();
        const collector = createDiagnosticsCollector();
        wireDiagnostics(page, collector);

        page.emit('pageerror', {message: 'Script error.'});

        expect(collector.diagnostics).toEqual(['PAGEERROR Script error.']);
    });

    it('wireDiagnostics_givenResponses_recordsOnlyTheFailedOnes', () => {
        const page = fakePage();
        const collector = createDiagnosticsCollector();
        wireDiagnostics(page, collector);

        page.emit('response', {status: () => 200, url: () => 'http://nginx/ok.js'});
        page.emit('response', {status: () => 399, url: () => 'http://nginx/redirect'});
        page.emit('response', {status: () => 400, url: () => 'http://nginx/bad'});
        page.emit('response', {status: () => 503, url: () => 'http://nginx/mapcontext.js'});

        expect(collector.diagnostics).toEqual(['RESPONSE 400 http://nginx/bad', 'RESPONSE 503 http://nginx/mapcontext.js']);
    });

    it('wireDiagnostics_givenRequestfailed_recordsItsErrorTextAndUrl', () => {
        const page = fakePage();
        const collector = createDiagnosticsCollector();
        wireDiagnostics(page, collector);

        page.emit('requestfailed', {failure: () => ({errorText: 'net::ERR_CONNECTION_RESET'}), url: () => 'http://assets/mapcontext.js'});

        expect(collector.diagnostics).toEqual(['REQUESTFAILED net::ERR_CONNECTION_RESET http://assets/mapcontext.js']);
    });

    it('wireDiagnostics_givenConsoleMessagesPastTheCap_stopsResolvingThem', async () => {
        const page = fakePage();
        const collector = createDiagnosticsCollector();
        const pending = wireDiagnostics(page, collector);
        for (let i = 0; i < 200; i++) {
            collector.recordDiagnostic(`line ${i}`);
        }

        page.emit('console', fakeMessage('log', [fakeArg('one too many')], 'one too many'));
        page.emit('console', fakeMessage('log', [fakeArg('two too many')], 'two too many'));
        await Promise.all(pending);

        expect(pending).toEqual([]);
        expect(collector.diagnostics).toHaveLength(201);
        expect(collector.diagnostics[199]).toBe('line 199');
        expect(collector.diagnostics[200]).toBe('... further browser events suppressed after 200 entries');
    });

    it('wireDiagnostics_givenPageerror_recordsItsStack', () => {
        const page = fakePage();
        const collector = createDiagnosticsCollector();
        wireDiagnostics(page, collector);

        const error = new Error('uncaught in page');
        page.emit('pageerror', error);

        expect(collector.diagnostics).toEqual([`PAGEERROR ${error.stack}`]);
    });
});

/**
 * A stand-in for a freshly opened preview page: `outcome` 'finished' resolves #finished_loading,
 * 'missing' times the selector wait out, 'gotoFails' makes the navigation itself throw.
 */
function fakeLoadedPage(outcome) {
    return {
        goto: vi.fn(async () => {
            if (outcome === 'gotoFails') {
                throw new Error('Navigation timeout of 15000 ms exceeded');
            }
        }),
        waitForSelector: vi.fn(async () => {
            if (outcome === 'missing') {
                throw new Error('Waiting for selector `#finished_loading` failed');
            }
        }),
        evaluate: async () => ({readyState: 'complete', hasMapContextStatic: false}),
        close: vi.fn(async () => {}),
    };
}

function fakeOpenPage(outcomes) {
    const pages = outcomes.map(fakeLoadedPage);
    let opened = 0;

    const openPage = vi.fn(async () => ({
        page: pages[opened++],
        diagnostics: ['REQUESTFAILED net::ERR_CONNECTION_RESET http://assets/mapcontext.js'],
        pendingConsoleDiagnostics: [],
    }));

    return {openPage, pages};
}

const LOAD_OPTIONS = {maxLoads: 3, loadTimeoutMs: 15000, graceMs: 2000};

describe('loadUntilFinished', () => {
    it('loadUntilFinished_givenFirstLoadFinishes_returnsItsPageWithoutReports', async () => {
        const {openPage, pages} = fakeOpenPage(['finished']);

        const result = await loadUntilFinished(openPage, 'http://nginx/preview/1', LOAD_OPTIONS);

        expect(result.page).toBe(pages[0]);
        expect(result.failedLoadReports).toEqual([]);
        expect(openPage).toHaveBeenCalledTimes(1);
        expect(pages[0].goto).toHaveBeenCalledWith('http://nginx/preview/1', {timeout: 15000});
        expect(pages[0].waitForSelector).toHaveBeenCalledWith('#finished_loading', {timeout: 2000});
        expect(pages[0].close).not.toHaveBeenCalled();
    });

    it('loadUntilFinished_givenFirstLoadMissesMarker_reloadsAndReportsTheFailedLoad', async () => {
        const {openPage, pages} = fakeOpenPage(['missing', 'finished']);

        const result = await loadUntilFinished(openPage, 'http://nginx/preview/1', LOAD_OPTIONS);

        expect(result.page).toBe(pages[1]);
        expect(pages[0].close).toHaveBeenCalledTimes(1);
        expect(result.failedLoadReports).toHaveLength(1);
        expect(result.failedLoadReports[0]).toContain('Page load 1 of 3 failed');
        expect(result.failedLoadReports[0]).toContain('Page state: {"readyState":"complete","hasMapContextStatic":false}');
        expect(result.failedLoadReports[0]).toContain('REQUESTFAILED net::ERR_CONNECTION_RESET');
    });

    it('loadUntilFinished_givenNavigationThrows_treatsItAsAFailedLoadAndReloads', async () => {
        const {openPage, pages} = fakeOpenPage(['gotoFails', 'finished']);

        const result = await loadUntilFinished(openPage, 'http://nginx/preview/1', LOAD_OPTIONS);

        expect(result.page).toBe(pages[1]);
        expect(result.failedLoadReports[0]).toContain('Navigation timeout of 15000 ms exceeded');
    });

    it('loadUntilFinished_givenEveryLoadFails_returnsNullPageAndOneReportPerLoad', async () => {
        const {openPage, pages} = fakeOpenPage(['missing', 'gotoFails', 'missing']);

        const result = await loadUntilFinished(openPage, 'http://nginx/preview/1', LOAD_OPTIONS);

        expect(result.page).toBeNull();
        expect(result.failedLoadReports).toHaveLength(3);
        expect(result.failedLoadReports[2]).toContain('Page load 3 of 3 failed');
        expect(openPage).toHaveBeenCalledTimes(3);
        pages.forEach(page => expect(page.close).toHaveBeenCalledTimes(1));
    });

    it('loadUntilFinished_givenAFailedLoadWithoutBrowserEvents_saysSoInTheReport', async () => {
        const page = fakeLoadedPage('missing');
        const openPage = async () => ({page, diagnostics: [], pendingConsoleDiagnostics: []});

        const result = await loadUntilFinished(openPage, 'http://nginx/preview/1', {...LOAD_OPTIONS, maxLoads: 1});

        expect(result.failedLoadReports).toHaveLength(1);
        expect(result.failedLoadReports[0]).toContain('Browser reported no console output, page errors or failed requests.');
        expect(result.failedLoadReports[0]).not.toContain('Browser events:');
    });

    it('loadUntilFinished_givenAConsoleMessageStillResolving_waitsForItBeforeReporting', async () => {
        const page = fakeLoadedPage('missing');
        const diagnostics = [null];
        let resolveConsoleText;
        const pendingConsoleText = new Promise(resolve => {
            resolveConsoleText = resolve;
        }).then(text => diagnostics[0] = text);
        const openPage = async () => ({page, diagnostics, pendingConsoleDiagnostics: [pendingConsoleText]});
        setTimeout(() => resolveConsoleText('CONSOLE ERR the last words'));

        const result = await loadUntilFinished(openPage, 'http://nginx/preview/1', {...LOAD_OPTIONS, maxLoads: 1});

        expect(result.failedLoadReports[0]).toContain('Browser events:\nCONSOLE ERR the last words');
    });

    it('loadUntilFinished_givenThePageStateCannotBeRead_reportsWhy', async () => {
        const page = fakeLoadedPage('missing');
        page.evaluate = async () => {
            throw new Error('Execution context was destroyed');
        };
        const openPage = async () => ({page, diagnostics: [], pendingConsoleDiagnostics: []});

        const result = await loadUntilFinished(openPage, 'http://nginx/preview/1', {...LOAD_OPTIONS, maxLoads: 1});

        expect(result.failedLoadReports[0]).toContain('Page state: {"error":"Could not read page state: Execution context was destroyed"}');
    });

    it('loadUntilFinished_givenClosingAFailedPageRejects_stillReloads', async () => {
        const {openPage, pages} = fakeOpenPage(['missing', 'finished']);
        pages[0].close.mockRejectedValue(new Error('Target closed'));

        const result = await loadUntilFinished(openPage, 'http://nginx/preview/1', LOAD_OPTIONS);

        expect(result.page).toBe(pages[1]);
        expect(result.failedLoadReports).toHaveLength(1);
    });
});

const RENDER_TARGET = {url: 'http://nginx/preview/4', targetFile: '/tmp/abc.png', viewportWidth: '900', viewportHeight: '600'};
const GENEROUS_LIMITS = {deadlineMs: 60000, stepTimeoutMs: 60000, closeTimeoutMs: 60000};
const SHORT_MS = 50;

const never = () => new Promise(() => {});

/** The render's exit code, or 'still running' when a missing bound would otherwise hang the test. */
const settled = (render) => Promise.race([
    render,
    new Promise(resolve => setTimeout(resolve, 3000, 'still running')),
]);

/** A browser whose only page loads at once; `page` and `browser` override single methods, to make one of them hang. */
function fakeBrowser({page: pageOverrides = {}, browser: browserOverrides = {}} = {}) {
    const page = Object.assign(fakePage(), {
        setCookie: async () => {},
        setViewport: vi.fn(async () => {}),
        goto: vi.fn(async () => {}),
        waitForSelector: async () => {},
        evaluate: async () => ({readyState: 'loading'}),
        screenshot: vi.fn(async () => {}),
        close: async () => {},
    }, pageOverrides);
    const browser = {newPage: async () => page, close: vi.fn(async () => {}), ...browserOverrides};

    return {page, browser, launch: async () => browser};
}

describe('renderWithinDeadline', () => {
    let consoleErrorSpy;

    beforeEach(() => {
        consoleErrorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
        vi.spyOn(console, 'log').mockImplementation(() => {});
    });

    afterEach(() => {
        vi.restoreAllMocks();
    });

    const reported = () => consoleErrorSpy.mock.calls.map(([line]) => line).join('\n');

    it('renderWithinDeadline_givenNormalRender_takesTheScreenshotAndReportsNothing', async () => {
        const {page, browser, launch} = fakeBrowser();

        const exitCode = await renderWithinDeadline(RENDER_TARGET, GENEROUS_LIMITS, launch);

        expect(exitCode).toBe(0);
        expect(page.goto).toHaveBeenCalledWith('http://nginx/preview/4', {timeout: 15000});
        expect(page.setViewport).toHaveBeenCalledWith({width: 900, height: 600});
        expect(page.screenshot).toHaveBeenCalledWith({path: '/tmp/abc.png'});
        expect(browser.close).toHaveBeenCalledTimes(1);
        expect(consoleErrorSpy).not.toHaveBeenCalled();
    });

    it('renderWithinDeadline_givenNormalRender_leavesNoTimerBehind', async () => {
        const setTimeoutSpy = vi.spyOn(globalThis, 'setTimeout');
        const clearTimeoutSpy = vi.spyOn(globalThis, 'clearTimeout');
        const {launch} = fakeBrowser();

        await renderWithinDeadline(RENDER_TARGET, GENEROUS_LIMITS, launch);

        const boundTimers = setTimeoutSpy.mock.results
            .filter((_, index) => setTimeoutSpy.mock.calls[index][1] === 60000)
            .map(({value}) => value);
        const clearedTimers = clearTimeoutSpy.mock.calls.map(([timer]) => timer);
        expect(boundTimers).toHaveLength(4);
        expect(clearedTimers).toEqual(expect.arrayContaining(boundTimers));
    });

    it('renderWithinDeadline_givenScreenshotNeverResolves_failsAtTheDeadlineAndNamesTheStep', async () => {
        const {page, launch} = fakeBrowser({page: {screenshot: never}});
        page.goto = async () => page.emit('requestfailed', {failure: () => ({errorText: 'net::ERR_ABORTED'}), url: () => 'http://assets/tile.png'});

        const exitCode = await settled(renderWithinDeadline(RENDER_TARGET, {...GENEROUS_LIMITS, deadlineMs: 700}, launch));

        expect(exitCode).toBe(1);
        expect(reported()).toContain('The render did not finish within 700ms');
        expect(reported()).toContain('Last step reached: Taking screenshot, entered');
        expect(reported()).toContain('Browser events of the open page:\nREQUESTFAILED net::ERR_ABORTED http://assets/tile.png');
    });

    it('renderWithinDeadline_givenScreenshotNeverResolves_failsAtTheStepTimeoutAndClosesTheBrowser', async () => {
        const {browser, launch} = fakeBrowser({page: {screenshot: never}});

        const exitCode = await settled(renderWithinDeadline(RENDER_TARGET, {...GENEROUS_LIMITS, stepTimeoutMs: SHORT_MS}, launch));

        expect(exitCode).toBe(1);
        expect(browser.close).toHaveBeenCalledTimes(1);
        expect(reported()).toContain('Taking the screenshot did not finish within 50ms');
        expect(reported()).toContain('Last step reached: Closing browser (after: Taking screenshot)');
    });

    it('renderWithinDeadline_givenLaunchNeverResolves_failsAtTheStepTimeout', async () => {
        const exitCode = await settled(renderWithinDeadline(RENDER_TARGET, {...GENEROUS_LIMITS, stepTimeoutMs: SHORT_MS}, never));

        expect(exitCode).toBe(1);
        expect(reported()).toContain('Creating the browser did not finish within 50ms');
        expect(reported()).toContain('Last step reached: Creating browser');
    });

    it('renderWithinDeadline_givenCloseNeverResolvesAfterTheScreenshot_succeedsAndReportsTheClose', async () => {
        const {page, launch} = fakeBrowser({browser: {close: never}});

        const exitCode = await settled(renderWithinDeadline(RENDER_TARGET, {...GENEROUS_LIMITS, closeTimeoutMs: SHORT_MS}, launch));

        expect(exitCode).toBe(0);
        expect(page.screenshot).toHaveBeenCalledTimes(1);
        expect(reported()).toBe('Browser did not close cleanly: Closing the browser did not finish within 50ms');
    });

    it('renderWithinDeadline_givenDeadlinePassesWhileClosingAfterTheScreenshot_succeeds', async () => {
        const {launch} = fakeBrowser({browser: {close: never}});

        const exitCode = await settled(renderWithinDeadline(RENDER_TARGET, {...GENEROUS_LIMITS, deadlineMs: 700}, launch));

        expect(exitCode).toBe(0);
        expect(reported()).toContain('Last step reached: Closing browser (after: Taking screenshot)');
    });

    it('renderWithinDeadline_givenPageStateReadNeverResolvesOnASecondLoad_reportsTheFirstLoadAndTheStep', async () => {
        const evaluate = vi.fn(never).mockResolvedValueOnce({readyState: 'loading'});
        const goto = async () => { throw new Error('Navigation timeout of 15000 ms exceeded'); };
        const {launch} = fakeBrowser({page: {goto, evaluate}});

        const exitCode = await settled(renderWithinDeadline(RENDER_TARGET, {...GENEROUS_LIMITS, deadlineMs: SHORT_MS}, launch));

        expect(exitCode).toBe(1);
        expect(reported()).toContain('Page load 1 of 3 failed');
        expect(reported()).toContain(
            'Last step reached: Reading the page state after failed page load 2 of 3 (Navigation timeout of 15000 ms exceeded)');
    });

    it('renderWithinDeadline_givenEveryPageLoadFails_reportsEachLoadOnce', async () => {
        const goto = async () => { throw new Error('Navigation timeout of 15000 ms exceeded'); };
        const {page, launch} = fakeBrowser({page: {goto}});

        const exitCode = await renderWithinDeadline(RENDER_TARGET, GENEROUS_LIMITS, launch);

        expect(exitCode).toBe(1);
        expect(page.screenshot).not.toHaveBeenCalled();
        expect(reported().match(/Page load \d of 3 failed/g)).toEqual(
            ['Page load 1 of 3 failed', 'Page load 2 of 3 failed', 'Page load 3 of 3 failed']);
        expect(reported()).toContain('#finished_loading did not appear in any of 3 page loads');
    });
});
