import {InlineCode} from '../../inlinecode.ts';
import {CommonMapsEmbedMessageApi} from './embedmessageapi.ts';
import {METRIC_CATEGORY_DUNGEON_ROUTE_MDT_COPY, METRIC_TAG_MDT_COPY_EMBED} from '../../../constants.ts';
globalThis.$ = globalThis.jQuery = require('jquery');

describe('CommonMapsEmbedMessageApi', () => {
    let mdtExportUrl;
    let sendMetricForDungeonRoute;
    let heatmapSearchSidebar;

    beforeEach(() => {
        mdtExportUrl = 'http://localhost:8008/ajax/abc123/mdtExport?signature=sig';
        sendMetricForDungeonRoute = vi.fn();

        globalThis.getState = vi.fn(() => ({
            getMapContext: () => ({getMdtExportUrl: () => mdtExportUrl}),
            sendMetricForDungeonRoute: sendMetricForDungeonRoute,
        }));
        heatmapSearchSidebar = new (class extends InlineCode {
            searchWithFilters = vi.fn();
        })('sidebar', 'common/maps/heatmapsearchsidebar', {});
        globalThis._inlineManager = {
            getInlineCode: vi.fn((bladePath) => bladePath === 'common/maps/heatmapsearchsidebar' ? heatmapSearchSidebar : []),
        };
        vi.spyOn(console, 'error').mockImplementation(() => {
        });
        vi.spyOn(console, 'log').mockImplementation(() => {
        });
        vi.spyOn(console, 'warn').mockImplementation(() => {
        });
    });

    afterEach(() => {
        vi.restoreAllMocks();
    });

    /**
     * Activates the API and returns the message listener it registered on the window.
     * @param {Object} options
     * @returns {Function}
     */
    function activateAndCaptureMessageListener(options = {mdtStringCopyEnabled: true}) {
        const addEventListener = vi.spyOn(window, 'addEventListener').mockImplementation(() => {
        });

        new CommonMapsEmbedMessageApi('id', 'common/maps/embedmessageapi', options).activate();

        const call = addEventListener.mock.calls.find(([type]) => type === 'message');
        return call[1];
    }

    /**
     * @param {Object} data
     * @param {string} origin
     * @returns {{origin: string, data: Object, source: {postMessage: Function}}}
     */
    function buildMessageEvent(data, origin = 'https://raider.io') {
        return {origin: origin, data: data, source: {postMessage: vi.fn()}};
    }

    it('onMessage_givenGetMdtString_repliesWithMdtStringAndRequestId', () => {
        // Arrange
        const ajaxSpy = vi.spyOn($, 'ajax').mockImplementation((options) => {
            options.success({mdt_string: 'dGhlIG1kdCBzdHJpbmc='});
        });
        const listener = activateAndCaptureMessageListener();
        const event = buildMessageEvent({function: 'getMdtString', requestId: 'req-42'});

        // Act
        const result = listener(event);

        // Assert
        expect(result).toBe(true);
        expect(ajaxSpy).toHaveBeenCalledWith(expect.objectContaining({type: 'GET', url: mdtExportUrl}));
        expect(event.source.postMessage).toHaveBeenCalledWith(
            {function: 'mdtString', requestId: 'req-42', mdtString: 'dGhlIG1kdCBzdHJpbmc='},
            'https://raider.io'
        );
        expect(sendMetricForDungeonRoute).toHaveBeenCalledWith(METRIC_CATEGORY_DUNGEON_ROUTE_MDT_COPY, METRIC_TAG_MDT_COPY_EMBED);
    });

    it.each([
        ['https://raiderio.com'],
        ['https://classic.raiderio.com'],
        ['https://staging.raiderio.dev'],
    ])('onMessage_givenRaiderIOOrigin_%s_replies', (origin) => {
        // Arrange
        vi.spyOn($, 'ajax').mockImplementation((options) => {
            options.success({mdt_string: 'abc'});
        });
        const listener = activateAndCaptureMessageListener();
        const event = buildMessageEvent({function: 'getMdtString', requestId: 1}, origin);

        // Act
        listener(event);

        // Assert
        expect(event.source.postMessage).toHaveBeenCalledWith(
            {function: 'mdtString', requestId: 1, mdtString: 'abc'},
            origin
        );
    });

    it('onMessage_givenExportRequestFails_repliesWithNullAndError', () => {
        // Arrange
        vi.spyOn($, 'ajax').mockImplementation((options) => {
            options.error({status: 500});
        });
        const listener = activateAndCaptureMessageListener();
        const event = buildMessageEvent({function: 'getMdtString', requestId: 'req-1'});

        // Act
        listener(event);

        // Assert
        expect(event.source.postMessage).toHaveBeenCalledWith(
            {function: 'mdtString', requestId: 'req-1', mdtString: null, error: 'MDT export failed'},
            'https://raider.io'
        );
    });

    it('onMessage_givenExpiredExportUrl_repliesWithExpiredError', () => {
        // Arrange
        vi.spyOn($, 'ajax').mockImplementation((options) => {
            options.error({status: 403});
        });
        const listener = activateAndCaptureMessageListener();
        const event = buildMessageEvent({function: 'getMdtString', requestId: 'req-1'});

        // Act
        listener(event);

        // Assert
        expect(event.source.postMessage).toHaveBeenCalledWith(
            {function: 'mdtString', requestId: 'req-1', mdtString: null, error: 'MDT export url expired'},
            'https://raider.io'
        );
    });

    it('onMessage_givenMdtStringCopyDisabled_repliesWithErrorWithoutRequest', () => {
        // Arrange
        const ajaxSpy = vi.spyOn($, 'ajax').mockImplementation(() => {
        });
        const listener = activateAndCaptureMessageListener({mdtStringCopyEnabled: false});
        const event = buildMessageEvent({function: 'getMdtString', requestId: 'req-1'});

        // Act
        const result = listener(event);

        // Assert
        expect(result).toBe(true);
        expect(ajaxSpy).not.toHaveBeenCalled();
        expect(event.source.postMessage).toHaveBeenCalledWith(
            {function: 'mdtString', requestId: 'req-1', mdtString: null, error: 'MDT export is not available for this route'},
            'https://raider.io'
        );
    });

    it('onMessage_givenNoExportUrlInMapContext_repliesWithErrorWithoutRequest', () => {
        // Arrange
        mdtExportUrl = undefined;
        const ajaxSpy = vi.spyOn($, 'ajax').mockImplementation(() => {
        });
        const listener = activateAndCaptureMessageListener();
        const event = buildMessageEvent({function: 'getMdtString', requestId: 'req-1'});

        // Act
        listener(event);

        // Assert
        expect(ajaxSpy).not.toHaveBeenCalled();
        expect(event.source.postMessage).toHaveBeenCalledWith(
            {function: 'mdtString', requestId: 'req-1', mdtString: null, error: 'MDT export is not available for this route'},
            'https://raider.io'
        );
    });

    it.each([
        ['https://evil.example'],
        ['https://raider.io.evil.example'],
        ['https://notraider.io'],
        ['https://raiderio.com.evil.example'],
        ['https://notraiderio.com'],
        ['null'],
    ])('onMessage_givenUntrustedOrigin_%s_ignoresMessage', (origin) => {
        // Arrange
        const ajaxSpy = vi.spyOn($, 'ajax').mockImplementation((options) => {
            options.success({mdt_string: 'abc'});
        });
        const listener = activateAndCaptureMessageListener();
        const event = buildMessageEvent({function: 'getMdtString', requestId: 'req-1'}, origin);

        // Act
        const result = listener(event);

        // Assert
        expect(result).toBe(false);
        expect(ajaxSpy).not.toHaveBeenCalled();
        expect(event.source.postMessage).not.toHaveBeenCalled();
    });

    it('onMessage_givenSetFilters_appliesFiltersToHeatmapSearchSidebarWithoutReply', () => {
        // Arrange
        const listener = activateAndCaptureMessageListener();
        const event = buildMessageEvent({
            function: 'setFilters',
            requestId: 'req-1',
            type: 'player_spell',
            includeSpecIds: '62,63',
        });

        // Act
        const result = listener(event);

        // Assert
        expect(result).toBe(true);
        expect(heatmapSearchSidebar.searchWithFilters).toHaveBeenCalledWith({type: 'player_spell', includeSpecIds: '62,63'});
        expect(event.data.function).toBe('setFilters');
        expect(event.source.postMessage).not.toHaveBeenCalled();
    });

    it('onMessage_givenSetFiltersWithoutHeatmapSearchSidebar_logsErrorWithoutThrowingOrReplying', () => {
        // Arrange
        _inlineManager.getInlineCode.mockReturnValue([]);
        const listener = activateAndCaptureMessageListener();
        const event = buildMessageEvent({function: 'setFilters', type: 'player_spell'});
        let result;

        // Act
        const act = () => {
            result = listener(event);
        };

        // Assert
        expect(act).not.toThrow();
        expect(result).toBe(true);
        expect(_inlineManager.getInlineCode).toHaveBeenCalledWith('common/maps/heatmapsearchsidebar');
        expect(heatmapSearchSidebar.searchWithFilters).not.toHaveBeenCalled();
        expect(console.error).toHaveBeenCalledWith('Unable to find sidebar!');
        expect(event.source.postMessage).not.toHaveBeenCalled();
    });

    it('onMessage_givenSetFiltersFromUntrustedOrigin_ignoresMessage', () => {
        // Arrange
        const listener = activateAndCaptureMessageListener();
        const event = buildMessageEvent({function: 'setFilters', type: 'player_spell'}, 'https://evil.example');

        // Act
        const result = listener(event);

        // Assert
        expect(result).toBe(false);
        expect(heatmapSearchSidebar.searchWithFilters).not.toHaveBeenCalled();
    });

    it.each([
        ['doesNotExist'],
        ['constructor'],
        ['toString'],
    ])('onMessage_givenUnknownFunction_%s_repliesWithUnknownFunctionError', (functionName) => {
        // Arrange
        const ajaxSpy = vi.spyOn($, 'ajax').mockImplementation(() => {
        });
        const listener = activateAndCaptureMessageListener();
        const event = buildMessageEvent({function: functionName, requestId: 'req-1'});

        // Act
        const result = listener(event);

        // Assert
        expect(result).toBe(true);
        expect(ajaxSpy).not.toHaveBeenCalled();
        expect(heatmapSearchSidebar.searchWithFilters).not.toHaveBeenCalled();
        expect(event.source.postMessage).toHaveBeenCalledWith(
            {function: 'error', requestId: 'req-1', error: 'Unknown function'},
            'https://raider.io'
        );
    });

    it.each([
        [null],
        ['getMdtString'],
        [{requestId: 'req-1'}],
        [{function: 42, requestId: 'req-1'}],
    ])('onMessage_givenMessageWithoutFunctionName_%j_ignoresMessage', (data) => {
        // Arrange
        const listener = activateAndCaptureMessageListener();
        const event = buildMessageEvent(data);

        // Act
        const result = listener(event);

        // Assert
        expect(result).toBe(false);
        expect(event.source.postMessage).not.toHaveBeenCalled();
    });

    it('cleanup_givenActivated_removesMessageListener', () => {
        // Arrange
        vi.spyOn(window, 'addEventListener').mockImplementation(() => {
        });
        const removeEventListener = vi.spyOn(window, 'removeEventListener').mockImplementation(() => {
        });
        const messageApi = new CommonMapsEmbedMessageApi('id', 'common/maps/embedmessageapi', {mdtStringCopyEnabled: true});
        messageApi.activate();
        removeEventListener.mockClear();

        // Act
        messageApi.cleanup();

        // Assert
        expect(removeEventListener).toHaveBeenCalledWith('message', messageApi._onMessageListener);
    });
    describe('compare', () => {
        /**
         * Keeps the part of the RouteOverlayManager contract the API relies on: the legend entries, the setters and the
         * routeoverlaymanager:changed signal with the overlay that changed.
         */
        class FakeRouteOverlayManager {
            constructor(entries) {
                this.entries = entries;
                this.emphasis = null;
                this.differences = false;
                this.listeners = [];
            }

            register(name, listener, fn) {
                this.listeners.push({name, listener, fn});
            }

            unregister(name, listener) {
                this.listeners = this.listeners.filter(entry => entry.name !== name || entry.listener !== listener);
            }

            has(publicKey) {
                return this.entries.some(entry => entry.publicKey === publicKey);
            }

            setVisible(publicKey, visible) {
                let entry = this.entries.find(candidate => candidate.publicKey === publicKey);
                if (entry === undefined) {
                    return false;
                }
                entry.visible = visible;
                this._changed('visibility', {getPublicKey: () => publicKey, isVisible: () => entry.visible});
            }

            setEmphasis(publicKey) {
                this.emphasis = publicKey;
                this._changed('emphasis', publicKey === null ? null : {getPublicKey: () => publicKey, isVisible: () => true});
            }

            getEmphasis() {
                return this.emphasis;
            }

            setDifferences(differences) {
                this.differences = differences;
                this._changed('differences', null);
            }

            isDifferences() {
                return this.differences;
            }

            getLegendEntries() {
                return this.entries.map(entry => ({...entry}));
            }

            _changed(change, overlay) {
                this.listeners
                    .filter(entry => entry.name === 'routeoverlaymanager:changed')
                    .forEach(entry => entry.fn({data: {change: change, overlay: overlay}}));
            }
        }

        let routeOverlayManager;
        let sendMetricForPublicKey;
        let parentWindow;

        beforeEach(() => {
            routeOverlayManager = new FakeRouteOverlayManager([
                {
                    slot: 0, publicKey: 'routeA', color: '#e6194b', dashArray: null, title: 'Route A', authorName: 'Alice',
                    url: '/route/a', pullCount: 12, enemyForces: 320, visible: true, emphasised: false, onlyHereCount: null,
                },
                {
                    slot: 1, publicKey: 'routeB', color: '#3cb44b', dashArray: '8 4', title: 'Route B', authorName: null,
                    url: '/route/b', pullCount: 9, enemyForces: 305, visible: false, emphasised: false, onlyHereCount: null,
                },
            ]);
            sendMetricForPublicKey = vi.fn();
            globalThis.getState = vi.fn(() => ({
                getDungeonMap: () => ({routeOverlayManager: routeOverlayManager}),
                getMapContext: () => ({
                    getDungeonRoutes: () => [
                        {publicKey: 'routeA', mdtExportUrl: '/ajax/routeA/mdtExport?signature=a'},
                        {publicKey: 'routeB', mdtExportUrl: '/ajax/routeB/mdtExport?signature=b'},
                    ],
                }),
                sendMetricForDungeonRoute: sendMetricForDungeonRoute,
                sendMetricForPublicKey: sendMetricForPublicKey,
            }));
            parentWindow = {postMessage: vi.fn()};
            vi.spyOn(window, 'parent', 'get').mockReturnValue(parentWindow);
        });

        const COMPARE_OPTIONS = {mdtStringCopyEnabled: true, compareEnabled: true};

        const EXPECTED_ROUTES = [
            {publicKey: 'routeA', title: 'Route A', author: 'Alice', color: '#e6194b', visible: true, pulls: 12, enemyForces: 320},
            {publicKey: 'routeB', title: 'Route B', author: null, color: '#3cb44b', visible: false, pulls: 9, enemyForces: 305},
        ];

        it('onMessage_givenGetRoutes_repliesWithEveryRouteAndItsState', () => {
            // Arrange
            routeOverlayManager.emphasis = 'routeA';
            const listener = activateAndCaptureMessageListener(COMPARE_OPTIONS);
            const event = buildMessageEvent({function: 'getRoutes', requestId: 'req-1'});

            // Act
            const result = listener(event);

            // Assert
            expect(result).toBe(true);
            expect(event.source.postMessage).toHaveBeenCalledWith(
                {function: 'routes', requestId: 'req-1', routes: EXPECTED_ROUTES, differences: false, emphasis: 'routeA'},
                'https://raider.io'
            );
        });

        it.each([
            ['getRoutes', {}],
            ['setRouteVisibility', {publicKey: 'routeA', visible: false}],
            ['setRouteEmphasis', {publicKey: 'routeA'}],
            ['setDifferences', {enabled: true}],
        ])('onMessage_given%sFromUntrustedOrigin_ignoresMessage', (functionName, payload) => {
            // Arrange
            const listener = activateAndCaptureMessageListener(COMPARE_OPTIONS);
            const event = buildMessageEvent({function: functionName, requestId: 'req-1', ...payload}, 'https://evil.example');

            // Act
            const result = listener(event);

            // Assert
            expect(result).toBe(false);
            expect(event.source.postMessage).not.toHaveBeenCalled();
            expect(routeOverlayManager.entries[0].visible).toBe(true);
            expect(routeOverlayManager.emphasis).toBeNull();
            expect(routeOverlayManager.differences).toBe(false);
        });

        it.each([
            ['getRoutes'],
            ['setRouteVisibility'],
            ['setRouteEmphasis'],
            ['setDifferences'],
        ])('onMessage_given%sOnASingleRouteEmbed_repliesWithUnknownFunctionError', (functionName) => {
            // Arrange
            const listener = activateAndCaptureMessageListener({mdtStringCopyEnabled: true});
            const event = buildMessageEvent({function: functionName, requestId: 'req-1', publicKey: 'routeA', visible: false, enabled: true});

            // Act
            listener(event);

            // Assert
            expect(event.source.postMessage).toHaveBeenCalledWith(
                {function: 'error', requestId: 'req-1', error: 'Unknown function'},
                'https://raider.io'
            );
            expect(routeOverlayManager.entries[0].visible).toBe(true);
        });

        it('onMessage_givenSetRouteVisibility_switchesTheRouteAndRepliesWithTheRoutes', () => {
            // Arrange
            const listener = activateAndCaptureMessageListener(COMPARE_OPTIONS);
            const event = buildMessageEvent({function: 'setRouteVisibility', requestId: 'req-2', publicKey: 'routeB', visible: true});

            // Act
            listener(event);

            // Assert
            expect(routeOverlayManager.entries[1].visible).toBe(true);
            expect(event.source.postMessage).toHaveBeenCalledWith({
                function: 'routes',
                requestId: 'req-2',
                routes: [EXPECTED_ROUTES[0], {...EXPECTED_ROUTES[1], visible: true}],
                differences: false,
                emphasis: null,
            }, 'https://raider.io');
        });

        it('onMessage_givenSetRouteVisibility_postsNoRouteVisibilityChangedBackToTheParent', () => {
            // Arrange
            const listener = activateAndCaptureMessageListener(COMPARE_OPTIONS);
            const event = buildMessageEvent({function: 'setRouteVisibility', requestId: 'req-2', publicKey: 'routeA', visible: false});

            // Act
            listener(event);

            // Assert
            expect(routeOverlayManager.entries[0].visible).toBe(false);
            expect(parentWindow.postMessage).not.toHaveBeenCalled();
        });

        it.each([
            ['setRouteVisibility', {publicKey: 'notARoute', visible: false}],
            ['setRouteVisibility', {visible: false}],
            ['setRouteEmphasis', {publicKey: 'notARoute'}],
            ['setRouteEmphasis', {publicKey: 42}],
            ['getMdtString', {publicKey: 'notARoute'}],
            ['getMdtString', {}],
        ])('onMessage_given%sWithUnknownKey_%j_repliesWithUnknownRouteError', (functionName, payload) => {
            // Arrange
            const ajaxSpy = vi.spyOn($, 'ajax').mockImplementation(() => {
            });
            const listener = activateAndCaptureMessageListener(COMPARE_OPTIONS);
            const event = buildMessageEvent({function: functionName, requestId: 'req-3', ...payload});

            // Act
            listener(event);

            // Assert
            expect(event.source.postMessage).toHaveBeenCalledWith(
                {function: 'error', requestId: 'req-3', error: 'Unknown route'},
                'https://raider.io'
            );
            expect(ajaxSpy).not.toHaveBeenCalled();
            expect(routeOverlayManager.entries.map(entry => entry.visible)).toEqual([true, false]);
            expect(routeOverlayManager.emphasis).toBeNull();
        });

        it.each([
            ['setRouteVisibility', {publicKey: 'routeA', visible: 'false'}, 'visible must be a boolean'],
            ['setDifferences', {enabled: 1}, 'enabled must be a boolean'],
        ])('onMessage_given%sWithANonBoolean_repliesWithAnError', (functionName, payload, error) => {
            // Arrange
            const listener = activateAndCaptureMessageListener(COMPARE_OPTIONS);
            const event = buildMessageEvent({function: functionName, requestId: 'req-4', ...payload});

            // Act
            listener(event);

            // Assert
            expect(event.source.postMessage).toHaveBeenCalledWith(
                {function: 'error', requestId: 'req-4', error: error},
                'https://raider.io'
            );
            expect(routeOverlayManager.entries[0].visible).toBe(true);
            expect(routeOverlayManager.differences).toBe(false);
        });

        it('onMessage_givenSetRouteEmphasis_emphasisesTheRouteAndRepliesWithTheRoutes', () => {
            // Arrange
            const listener = activateAndCaptureMessageListener(COMPARE_OPTIONS);
            const event = buildMessageEvent({function: 'setRouteEmphasis', requestId: 'req-5', publicKey: 'routeB'});

            // Act
            listener(event);

            // Assert
            expect(routeOverlayManager.emphasis).toBe('routeB');
            expect(event.source.postMessage).toHaveBeenCalledWith(
                {function: 'routes', requestId: 'req-5', routes: EXPECTED_ROUTES, differences: false, emphasis: 'routeB'},
                'https://raider.io'
            );
        });

        it('onMessage_givenSetRouteEmphasisToNull_clearsTheEmphasis', () => {
            // Arrange
            routeOverlayManager.emphasis = 'routeA';
            const listener = activateAndCaptureMessageListener(COMPARE_OPTIONS);
            const event = buildMessageEvent({function: 'setRouteEmphasis', requestId: 'req-6', publicKey: null});

            // Act
            listener(event);

            // Assert
            expect(routeOverlayManager.emphasis).toBeNull();
            expect(event.source.postMessage).toHaveBeenCalledWith(
                {function: 'routes', requestId: 'req-6', routes: EXPECTED_ROUTES, differences: false, emphasis: null},
                'https://raider.io'
            );
        });

        it('onMessage_givenSetDifferences_showsTheDifferencesAndRepliesWithTheRoutes', () => {
            // Arrange
            const listener = activateAndCaptureMessageListener(COMPARE_OPTIONS);
            const event = buildMessageEvent({function: 'setDifferences', requestId: 'req-7', enabled: true});

            // Act
            listener(event);

            // Assert
            expect(routeOverlayManager.differences).toBe(true);
            expect(event.source.postMessage).toHaveBeenCalledWith(
                {function: 'routes', requestId: 'req-7', routes: EXPECTED_ROUTES, differences: true, emphasis: null},
                'https://raider.io'
            );
        });

        it('onMessage_givenGetMdtStringWithPublicKey_repliesWithThatRoutesString', () => {
            // Arrange
            const ajaxSpy = vi.spyOn($, 'ajax').mockImplementation((options) => {
                options.success({mdt_string: 'cm91dGVC'});
            });
            const listener = activateAndCaptureMessageListener(COMPARE_OPTIONS);
            const event = buildMessageEvent({function: 'getMdtString', requestId: 'req-8', publicKey: 'routeB'});

            // Act
            listener(event);

            // Assert
            expect(ajaxSpy).toHaveBeenCalledWith(expect.objectContaining({type: 'GET', url: '/ajax/routeB/mdtExport?signature=b'}));
            expect(event.source.postMessage).toHaveBeenCalledWith(
                {function: 'mdtString', requestId: 'req-8', publicKey: 'routeB', mdtString: 'cm91dGVC'},
                'https://raider.io'
            );
            expect(sendMetricForPublicKey).toHaveBeenCalledWith('routeB', METRIC_CATEGORY_DUNGEON_ROUTE_MDT_COPY, METRIC_TAG_MDT_COPY_EMBED);
            expect(sendMetricForDungeonRoute).not.toHaveBeenCalled();
        });

        it('setVisible_givenTheUserSwitchesARouteAfterAMessage_postsRouteVisibilityChangedToThatOrigin', () => {
            // Arrange
            const listener = activateAndCaptureMessageListener(COMPARE_OPTIONS);
            listener(buildMessageEvent({function: 'getRoutes', requestId: 'req-9'}, 'https://staging.raiderio.dev'));

            // Act
            routeOverlayManager.setVisible('routeA', false);

            // Assert
            expect(parentWindow.postMessage).toHaveBeenCalledTimes(1);
            expect(parentWindow.postMessage).toHaveBeenCalledWith(
                {function: 'routeVisibilityChanged', publicKey: 'routeA', visible: false},
                'https://staging.raiderio.dev'
            );
        });

        it('setVisible_givenNoMessageYetButAValidReferrer_postsRouteVisibilityChangedToTheReferrersOrigin', () => {
            // Arrange
            vi.spyOn(document, 'referrer', 'get').mockReturnValue('https://raider.io/mythic-plus-routes?x=1');
            activateAndCaptureMessageListener(COMPARE_OPTIONS);

            // Act
            routeOverlayManager.setVisible('routeB', true);

            // Assert
            expect(parentWindow.postMessage).toHaveBeenCalledWith(
                {function: 'routeVisibilityChanged', publicKey: 'routeB', visible: true},
                'https://raider.io'
            );
        });

        it.each([
            [''],
            ['https://evil.example/page'],
        ])('setVisible_givenNoMessageYetAndReferrer_%s_postsNothing', (referrer) => {
            // Arrange
            vi.spyOn(document, 'referrer', 'get').mockReturnValue(referrer);
            activateAndCaptureMessageListener(COMPARE_OPTIONS);

            // Act
            routeOverlayManager.setVisible('routeA', false);

            // Assert
            expect(routeOverlayManager.entries[0].visible).toBe(false);
            expect(parentWindow.postMessage).not.toHaveBeenCalled();
        });

        it('setEmphasis_givenTheUserHoversARoute_postsNothing', () => {
            // Arrange
            const listener = activateAndCaptureMessageListener(COMPARE_OPTIONS);
            listener(buildMessageEvent({function: 'getRoutes', requestId: 'req-10'}));

            // Act
            routeOverlayManager.setEmphasis('routeA');

            // Assert
            expect(routeOverlayManager.emphasis).toBe('routeA');
            expect(parentWindow.postMessage).not.toHaveBeenCalled();
        });

        it('cleanup_givenCompareEnabled_stopsFollowingTheManager', () => {
            // Arrange
            vi.spyOn(window, 'addEventListener').mockImplementation(() => {
            });
            vi.spyOn(window, 'removeEventListener').mockImplementation(() => {
            });
            const messageApi = new CommonMapsEmbedMessageApi('id', 'common/maps/embedmessageapi', COMPARE_OPTIONS);
            messageApi.activate();
            messageApi._parentOrigin = 'https://raider.io';

            // Act
            messageApi.cleanup();
            routeOverlayManager.setVisible('routeA', false);

            // Assert
            expect(routeOverlayManager.listeners).toEqual([]);
            expect(parentWindow.postMessage).not.toHaveBeenCalled();
        });
    });
});
