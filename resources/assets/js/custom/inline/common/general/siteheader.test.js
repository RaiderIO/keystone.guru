// ---------------------------------------------------------------------------
// CommonGeneralSiteHeader is a global-script style class extending the bare
// global `InlineCode`. The hysteresis decision is a pure function
// (shouldShrinkHeader) so the flap-prevention logic is testable without DOM;
// the scroll-anchoring suppression needs one, but only a class on an element.
// ---------------------------------------------------------------------------
import {InlineCode} from '../../inlinecode.js';
import {CommonGeneralSiteheader, shouldShrinkHeader, calculateNavbarCollapseMaxHeight, installHeaderImageFallback, installSkipLink, HEADER_IMAGE_FALLBACK_SRC} from './siteheader.js';

describe('shouldShrinkHeader', () => {
    it('shouldShrinkHeader_givenTopOfPageNotShrunk_returnsFalse', () => {
        expect(shouldShrinkHeader(0, false)).toBe(false);
    });

    it('shouldShrinkHeader_givenScrollBelowShrinkThresholdNotShrunk_returnsFalse', () => {
        expect(shouldShrinkHeader(140, false)).toBe(false);
    });

    it('shouldShrinkHeader_givenScrollPastShrinkThresholdNotShrunk_returnsTrue', () => {
        expect(shouldShrinkHeader(141, false)).toBe(true);
    });

    it('shouldShrinkHeader_givenShrunkAndStillPastUnshrinkThreshold_returnsTrue', () => {
        // Between the two thresholds nothing changes - this is the hysteresis band
        expect(shouldShrinkHeader(100, true)).toBe(true);
        expect(shouldShrinkHeader(40, true)).toBe(true);
    });

    it('shouldShrinkHeader_givenShrunkAndScrolledBackToTop_returnsFalse', () => {
        expect(shouldShrinkHeader(39, true)).toBe(false);
        expect(shouldShrinkHeader(0, true)).toBe(false);
    });

    it('shouldShrinkHeader_givenShrinkInducedScrollNudge_neverUnshrinks', () => {
        // Arrange: user scrolls just past the shrink threshold; the header shrinks and the
        // document shortens by the header height delta (~35-40px), nudging scrollY down.
        const headerHeightDelta = 40;
        const scrollY = 141;

        // Act
        const shrunk = shouldShrinkHeader(scrollY, false);
        const afterNudge = shouldShrinkHeader(scrollY - headerHeightDelta, shrunk);

        // Assert: the nudged position stays inside the hysteresis band - no flap
        expect(shrunk).toBe(true);
        expect(afterNudge).toBe(true);
    });
});

describe('CommonGeneralSiteHeader scroll anchoring', () => {
    /**
     * Build an instance wired straight to a shrink target, bypassing activate() - that path
     * needs a ResizeObserver and real layout, neither of which jsdom provides, and neither of
     * which the anchoring decision depends on.
     *
     * @param {boolean} currentlyShrunk
     * @returns {CommonGeneralSiteHeader}
     */
    function makeSiteheader(currentlyShrunk) {
        document.body.innerHTML = `<div id="site_header" class="ksg-header${currentlyShrunk ? ' ksg-header--shrink' : ''}"></div>`;

        const siteheader = new CommonGeneralSiteHeader('siteheader', 'common/general/siteheader', {});
        siteheader.shrinkTarget = document.getElementById('site_header');

        return siteheader;
    }

    /**
     * @param {number} scrollY
     */
    function scrollTo(scrollY) {
        window.scrollY = scrollY;
        // Well past MIN_SCROLLABLE_DISTANCE, so the page always counts as scrollable
        vi.spyOn(document.documentElement, 'scrollHeight', 'get').mockReturnValue(5000);
        window.innerHeight = 1000;
    }

    beforeEach(() => {
        vi.useFakeTimers();
        document.documentElement.style.removeProperty('overflow-anchor');
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('updateShrink_givenHeaderUnshrinks_suppressesScrollAnchoringForTheTransition', () => {
        // Arrange: shrunk header, scrolled back to the top
        const siteheader = makeSiteheader(true);
        scrollTo(0);

        // Act
        siteheader._updateShrink();

        // Assert: the class flipped and anchoring cannot move the scroll position meanwhile
        expect(siteheader.shrinkTarget.classList.contains('ksg-header--shrink')).toBe(false);
        expect(document.documentElement.style.overflowAnchor).toBe('none');
    });

    it('updateShrink_givenSuppressionWindowElapsed_restoresScrollAnchoring', () => {
        // Arrange
        const siteheader = makeSiteheader(true);
        scrollTo(0);
        siteheader._updateShrink();

        // Act
        vi.advanceTimersByTime(CommonGeneralSiteHeader.SCROLL_ANCHOR_SUPPRESSION_MS);

        // Assert: suppression is temporary - leaving it on would break anchoring site-wide
        expect(document.documentElement.style.overflowAnchor).toBe('');
    });

    it('updateShrink_givenSuppressionWindowStillOpen_keepsScrollAnchoringSuppressed', () => {
        // Arrange
        const siteheader = makeSiteheader(true);
        scrollTo(0);
        siteheader._updateShrink();

        // Act: the CSS transition (0.2s) must be fully covered
        vi.advanceTimersByTime(CommonGeneralSiteHeader.SCROLL_ANCHOR_SUPPRESSION_MS - 1);

        // Assert
        expect(document.documentElement.style.overflowAnchor).toBe('none');
    });

    it('updateShrink_givenHeaderShrinks_leavesScrollAnchoringAlone', () => {
        // Arrange: unshrunk header, scrolled past the shrink threshold
        const siteheader = makeSiteheader(false);
        scrollTo(500);

        // Act
        siteheader._updateShrink();

        // Assert: shrinking wants the compensation - it keeps mid-page content from jumping
        expect(siteheader.shrinkTarget.classList.contains('ksg-header--shrink')).toBe(true);
        expect(document.documentElement.style.overflowAnchor).toBe('');
    });

    it('updateShrink_givenShrinkWithinTheSuppressionWindow_restoresScrollAnchoringImmediately', () => {
        // Arrange: unshrink at the top, then scroll straight back down past the shrink
        // threshold before the suppression window has closed
        const siteheader = makeSiteheader(true);
        scrollTo(0);
        siteheader._updateShrink();

        // Act
        scrollTo(500);
        siteheader._updateShrink();

        // Assert: the shrink must not inherit the open window - it needs the compensation
        expect(siteheader.shrinkTarget.classList.contains('ksg-header--shrink')).toBe(true);
        expect(document.documentElement.style.overflowAnchor).toBe('');
    });

    it('updateShrink_givenNoStateChange_leavesScrollAnchoringAlone', () => {
        // Arrange: shrunk header inside the hysteresis band
        const siteheader = makeSiteheader(true);
        scrollTo(100);

        // Act
        siteheader._updateShrink();

        // Assert
        expect(siteheader.shrinkTarget.classList.contains('ksg-header--shrink')).toBe(true);
        expect(document.documentElement.style.overflowAnchor).toBe('');
    });

    it('updateShrink_givenAShrinkUnshrinkCycleWithinTheWindow_givesTheSecondUnshrinkAFullWindow', () => {
        // Arrange: unshrink, then shrink and unshrink again before the first timer would fire.
        // (An unshrink can only follow another unshrink through a shrink, which restores - so
        // this cycle is the only way a second suppression window is ever opened.)
        const siteheader = makeSiteheader(true);
        scrollTo(0);
        siteheader._updateShrink();

        vi.advanceTimersByTime(CommonGeneralSiteHeader.SCROLL_ANCHOR_SUPPRESSION_MS - 10);
        scrollTo(500);
        siteheader._updateShrink();
        scrollTo(0);
        siteheader._updateShrink();

        // Act: past the point the *first* timer would have fired
        vi.advanceTimersByTime(20);

        // Assert: a stale timer must not cut the second suppression window short
        expect(document.documentElement.style.overflowAnchor).toBe('none');
    });
});

describe('CommonGeneralSiteHeader minimum scrollable distance', () => {
    /**
     * @param {boolean} currentlyShrunk
     * @returns {CommonGeneralSiteHeader}
     */
    function makeSiteheader(currentlyShrunk) {
        document.body.innerHTML = `<div id="site_header" class="ksg-header${currentlyShrunk ? ' ksg-header--shrink' : ''}"></div>`;

        const siteheader = new CommonGeneralSiteHeader('siteheader', 'common/general/siteheader', {});
        siteheader.shrinkTarget = document.getElementById('site_header');

        return siteheader;
    }

    /**
     * @param {number} scrollY
     * @param {number} scrollableDistance
     */
    function scrollPage(scrollY, scrollableDistance) {
        window.innerHeight = 1000;
        vi.spyOn(document.documentElement, 'scrollHeight', 'get').mockReturnValue(1000 + scrollableDistance);
        window.scrollY = scrollY;
    }

    /**
     * @param {CommonGeneralSiteHeader} siteheader
     * @returns {boolean}
     */
    function isShrunk(siteheader) {
        return siteheader.shrinkTarget.classList.contains('ksg-header--shrink');
    }

    const headerHeightLoss = 40;

    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
        document.documentElement.style.removeProperty('overflow-anchor');
    });

    it('updateShrink_givenShrinkPushedTheDistanceBelowTheMinimum_staysShrunk', () => {
        // Arrange: shrunk at the bottom of a page that had 220px to scroll at full size
        const siteheader = makeSiteheader(true);
        scrollPage(220 - headerHeightLoss, 220 - headerHeightLoss);

        // Act
        siteheader._updateShrink();

        // Assert
        expect(isShrunk(siteheader)).toBe(true);
    });

    it('updateShrink_givenDistanceJustAboveTheMinimum_shrinksOnceWithoutFlapping', () => {
        // Arrange: full-size header, scrolled to the bottom of a page with 220px to scroll
        const siteheader = makeSiteheader(false);
        let toggles = 0;
        let previouslyShrunk = false;

        // Act: every frame the header's own height change moves the page between 220 and 180
        for (let frame = 0; frame < 10; frame++) {
            const scrollableDistance = isShrunk(siteheader) ? 220 - headerHeightLoss : 220;
            scrollPage(scrollableDistance, scrollableDistance);
            siteheader._updateShrink();

            if (isShrunk(siteheader) !== previouslyShrunk) {
                toggles++;
                previouslyShrunk = isShrunk(siteheader);
            }
        }

        // Assert
        expect(isShrunk(siteheader)).toBe(true);
        expect(toggles).toBe(1);
    });

    it('updateShrink_givenPageNeverReachesTheMinimum_neverShrinks', () => {
        // Arrange: full-size header at the bottom of a page with only 190px to scroll
        const siteheader = makeSiteheader(false);
        scrollPage(190, 190);

        // Act
        siteheader._updateShrink();

        // Assert
        expect(isShrunk(siteheader)).toBe(false);
    });

    it('updateShrink_givenExactlyTheMinimumDistance_shrinks', () => {
        // Arrange
        const siteheader = makeSiteheader(false);
        scrollPage(CommonGeneralSiteHeader.MIN_SCROLLABLE_DISTANCE, CommonGeneralSiteHeader.MIN_SCROLLABLE_DISTANCE);

        // Act
        siteheader._updateShrink();

        // Assert
        expect(isShrunk(siteheader)).toBe(true);
    });

    it('updateShrink_givenShrunkOnAShortPageAndScrolledBackToTheTop_unshrinks', () => {
        // Arrange: shrunk below the minimum distance, back near the top
        const siteheader = makeSiteheader(true);
        scrollPage(39, 220 - headerHeightLoss);

        // Act
        siteheader._updateShrink();

        // Assert: the hysteresis still decides the way back
        expect(isShrunk(siteheader)).toBe(false);
        expect(document.documentElement.style.overflowAnchor).toBe('none');
    });
});

describe('CommonGeneralSiteHeader.activate', () => {
    const previousGlobals = {};
    let resizeObservers;
    let animationFrames;
    let builtStrips;
    let builtSheets;

    beforeEach(() => {
        for (const name of ['ResizeObserver', 'requestAnimationFrame']) {
            previousGlobals[name] = globalThis[name];
        }
        resizeObservers = [];
        animationFrames = [];
        builtStrips     = [];
        builtSheets     = [];

        globalThis.ResizeObserver = class {
            constructor(callback) {
                this.callback = callback;
                this.observed = [];
                resizeObservers.push(this);
            }

            observe(element) {
                this.observed.push(element);
            }
        };
        vi.spyOn(CommonGeneralSiteheader.prototype, '_createDungeonStrip').mockImplementation((element) => {
            const strip = {
                element:     element,
                layoutCount: 0,
                updateLayout() {
                    this.layoutCount++;
                },
            };
            builtStrips.push(strip);

            return strip;
        });
        vi.spyOn(CommonGeneralSiteheader.prototype, '_createDungeonSheet').mockImplementation((element) => {
            const sheet = {element: element};
            builtSheets.push(sheet);

            return sheet;
        });
        globalThis.requestAnimationFrame = (callback) => animationFrames.push(callback);

        window.scrollY     = 0;
        window.innerHeight = 1000;
        vi.spyOn(document.documentElement, 'scrollHeight', 'get').mockReturnValue(5000);
    });

    afterEach(() => {
        for (const [name, value] of Object.entries(previousGlobals)) {
            globalThis[name] = value;
        }
        window.scrollY          = 0;
        document.body.innerHTML = '';
        document.documentElement.style.removeProperty('--ksg-header-height');
        document.documentElement.style.removeProperty('overflow-anchor');
    });

    /**
     * @returns {CommonGeneralSiteHeader}
     */
    function activateSiteheader() {
        const siteheader = new CommonGeneralSiteHeader('siteheader', 'common/general/siteheader', {});
        siteheader.activate();

        return siteheader;
    }

    /**
     * @param {string} id
     * @param {number} height
     */
    function setHeight(id, height) {
        document.getElementById(id).getBoundingClientRect = () => ({top: 0, bottom: height, width: 1200, height});
    }

    /**
     * @returns {Function[]} The window scroll listeners activate() registered
     */
    function scrollListenersOf(addEventListenerSpy) {
        return addEventListenerSpy.mock.calls.filter(([type]) => type === 'scroll').map(([, listener]) => listener);
    }

    it('activate_givenNoHeaderOnThePage_doesNothing', () => {
        // Arrange
        document.body.innerHTML = '<main></main>';

        // Act & Assert
        expect(() => activateSiteheader()).not.toThrow();
        expect(resizeObservers).toEqual([]);
        expect(document.documentElement.style.getPropertyValue('--ksg-header-height')).toBe('');
    });

    it('activate_givenAMapHeaderAroundTheSiteHeader_publishesTheMapHeadersHeight', () => {
        // Arrange - the map header also wraps the route bar, so it is the taller of the two
        document.body.innerHTML = `
            <div id="map_header">
                <div id="site_header" class="ksg-header ksg-header--shrink-forced"></div>
            </div>`;
        setHeight('map_header', 120.4);
        setHeight('site_header', 64);

        // Act
        activateSiteheader();

        // Assert
        expect(resizeObservers[0].observed).toEqual([document.getElementById('map_header')]);
        expect(document.documentElement.style.getPropertyValue('--ksg-header-height')).toBe('121px');
    });

    it('activate_givenTheHeaderResizes_republishesItsHeightAndLaysOutTheDungeonStrip', () => {
        // Arrange
        document.body.innerHTML = `
            <div id="site_header" class="ksg-header">
                <div class="dungeon_strip"></div>
            </div>`;
        setHeight('site_header', 96);
        activateSiteheader();
        setHeight('site_header', 64);

        // Act
        resizeObservers[0].callback();

        // Assert
        expect(builtStrips.map((strip) => strip.element)).toEqual([document.querySelector('.dungeon_strip')]);
        expect(builtStrips[0].layoutCount).toBe(2);
        expect(document.documentElement.style.getPropertyValue('--ksg-header-height')).toBe('64px');
    });

    it('activate_givenADungeonSheetOutsideTheHeader_buildsItAndGuardsItsImages', () => {
        // Arrange - the sheet lives under <body>, so the header's own image guard does not reach it
        document.body.innerHTML = `
            <div id="site_header" class="ksg-header"></div>
            <div id="dungeon_sheet"><img id="sheet_image" src="http://test/sm.webp" alt="" data-image-fallback/></div>`;

        // Act
        activateSiteheader();
        document.getElementById('sheet_image').dispatchEvent(new Event('error'));

        // Assert
        expect(builtSheets.map((sheet) => sheet.element)).toEqual([document.getElementById('dungeon_sheet')]);
        expect(document.getElementById('sheet_image').getAttribute('src')).toBe(HEADER_IMAGE_FALLBACK_SRC);
    });

    it('activate_givenASkipLink_focusesItsTargetOnClick', () => {
        // Arrange
        document.body.innerHTML = `
            <a class="skip_link" href="#main_content">Skip to content</a>
            <div id="site_header" class="ksg-header"></div>
            <div id="main_content" tabindex="-1"></div>`;
        activateSiteheader();

        // Act
        document.querySelector('.skip_link').click();

        // Assert
        expect(document.activeElement).toBe(document.getElementById('main_content'));
    });

    it('activate_givenAPageLoadedScrolledDown_shrinksTheHeaderStraightAway', () => {
        // Arrange
        document.body.innerHTML = '<div id="site_header" class="ksg-header"></div>';
        window.scrollY = 500;

        // Act
        activateSiteheader();

        // Assert
        expect(document.getElementById('site_header').classList.contains('ksg-header--shrink')).toBe(true);
    });

    it('activate_givenSeveralScrollEventsWithinAFrame_updatesTheShrinkOnceInThatFrame', () => {
        // Arrange
        document.body.innerHTML = '<div id="site_header" class="ksg-header"></div>';
        const addEventListenerSpy = vi.spyOn(window, 'addEventListener');
        activateSiteheader();
        const [onScroll] = scrollListenersOf(addEventListenerSpy);
        window.scrollY = 500;

        // Act
        onScroll();
        onScroll();
        const framesRequested = animationFrames.length;
        const shrunkBeforeTheFrame = document.getElementById('site_header').classList.contains('ksg-header--shrink');
        animationFrames[0]();

        // Assert
        expect(framesRequested).toBe(1);
        expect(shrunkBeforeTheFrame).toBe(false);
        expect(document.getElementById('site_header').classList.contains('ksg-header--shrink')).toBe(true);
    });

    it('activate_givenAScrollAfterTheFrameRan_requestsANewFrame', () => {
        // Arrange
        document.body.innerHTML = '<div id="site_header" class="ksg-header"></div>';
        const addEventListenerSpy = vi.spyOn(window, 'addEventListener');
        activateSiteheader();
        const [onScroll] = scrollListenersOf(addEventListenerSpy);
        onScroll();
        animationFrames[0]();

        // Act
        onScroll();

        // Assert
        expect(animationFrames).toHaveLength(2);
    });

    it('activate_givenAHeaderTheMapViewKeepsShrunk_registersNoScrollHandling', () => {
        // Arrange
        document.body.innerHTML = '<div id="site_header" class="ksg-header ksg-header--shrink ksg-header--shrink-forced"></div>';
        const addEventListenerSpy = vi.spyOn(window, 'addEventListener');

        // Act
        activateSiteheader();

        // Assert
        expect(scrollListenersOf(addEventListenerSpy)).toEqual([]);
        expect(document.getElementById('site_header').classList.contains('ksg-header--shrink')).toBe(true);
    });
});

describe('calculateNavbarCollapseMaxHeight', () => {
    it('calculateNavbarCollapseMaxHeight_givenRoomBelowTheBrandRow_returnsTheRemainingViewport', () => {
        // A 640px tall phone viewport with a 56px brand row above the collapse
        expect(calculateNavbarCollapseMaxHeight(640, 56, 8)).toBe(576);
    });

    it('calculateNavbarCollapseMaxHeight_givenFractionalLayout_roundsDownToStayInsideTheViewport', () => {
        // Rounding up would push the last item back below the fold - the whole bug (#4378)
        expect(calculateNavbarCollapseMaxHeight(640, 55.4, 8)).toBe(576);
    });

    it('calculateNavbarCollapseMaxHeight_givenNoRoomLeft_clampsAtZero', () => {
        // A viewport shorter than the header itself must not produce a negative max-height
        expect(calculateNavbarCollapseMaxHeight(50, 56, 8)).toBe(0);
    });
});

describe('CommonGeneralSiteHeader mobile menu height', () => {
    /**
     * Builds a header whose collapse reports a rect the way a real browser does: all zeros while
     * closed (Bootstrap fires `show.bs.collapse` before the element stops being `display: none`),
     * the real top once open.
     *
     * @param {number} openCollapseTop
     * @param {number} closedHeaderBottom
     * @returns {CommonGeneralSiteHeader}
     */
    function makeSiteheaderWithCollapse(openCollapseTop = 56, closedHeaderBottom = 64) {
        document.body.innerHTML = `
            <div id="site_header" class="ksg-header">
                <nav class="navbar navbar-second">
                    <div class="collapse navbar-collapse" id="mainNavbar"></div>
                </nav>
            </div>`;

        const siteheader = new CommonGeneralSiteHeader('siteheader', 'common/general/siteheader', {});
        siteheader.header = document.getElementById('site_header');
        siteheader.shrinkTarget = siteheader.header;
        siteheader._initNavbarCollapse();

        // jsdom lays nothing out, so geometry is stubbed the way the shrink tests stub
        // scrollHeight/innerHeight
        vi.spyOn(siteheader.header, 'getBoundingClientRect')
            .mockReturnValue({top: 0, bottom: closedHeaderBottom, width: 390, height: closedHeaderBottom});
        vi.spyOn(siteheader.navbarCollapse, 'getBoundingClientRect')
            .mockReturnValue({top: 0, bottom: 0, width: 0, height: 0});
        siteheader.openCollapse = () => siteheader.navbarCollapse.getBoundingClientRect
            .mockReturnValue({top: openCollapseTop, bottom: 400, width: 390, height: 400 - openCollapseTop});
        window.innerHeight = 640;

        return siteheader;
    }

    afterEach(() => {
        document.documentElement.style.removeProperty('--ksg-navbar-collapse-max-height');
    });

    it('showCollapse_givenTheMenuIsStillDisplayNone_capsItFromTheHeaderInsteadOfTheZeroRect', () => {
        // Arrange: Bootstrap triggers `show` before it removes `.collapse`, so the element is
        // still `display: none` and reports an all-zero rect
        const siteheader = makeSiteheaderWithCollapse();

        // Act
        siteheader.navbarCollapse.dispatchEvent(new Event('show.bs.collapse'));

        // Assert: 640 viewport - 64 closed header - 8 margin. Trusting the zero rect would give
        // 632px and leave a header's worth of menu below the fold - the bug itself (#4378)
        expect(document.documentElement.style.getPropertyValue('--ksg-navbar-collapse-max-height'))
            .toBe('568px');
    });

    it('onHeaderResized_givenTheMenuIsOpen_capsItToTheVisibleViewport', () => {
        // Arrange: the menu opening resizes the header, which is what drives the refinement
        const siteheader = makeSiteheaderWithCollapse();
        siteheader.openCollapse();

        // Act
        siteheader._updateNavbarCollapseMaxHeight();

        // Assert: 640 viewport - 56 collapse top - 8 margin
        expect(document.documentElement.style.getPropertyValue('--ksg-navbar-collapse-max-height'))
            .toBe('576px');
    });

    it('initNavbarCollapse_givenViewportResizedWhileOpen_recalculatesTheCap', () => {
        // Arrange: menu open on a tall viewport, then the browser chrome expands
        const siteheader = makeSiteheaderWithCollapse();
        siteheader.openCollapse();
        siteheader._updateNavbarCollapseMaxHeight();
        window.innerHeight = 400;

        // Act
        window.dispatchEvent(new Event('resize'));

        // Assert
        expect(document.documentElement.style.getPropertyValue('--ksg-navbar-collapse-max-height'))
            .toBe('336px');
    });

    it('onHeaderResized_givenTheHeaderGrowsBackWithTheMenuOpen_recalculatesTheCap', () => {
        // Arrange: the menu was opened while the header was shrunk; scrolling back to the top
        // gives the brand row its padding back and pushes the menu down. The ResizeObserver
        // fires on that height change - a cap measured against the shrunk row would be too
        // large and put the bottom items back out of reach
        const siteheader = makeSiteheaderWithCollapse(48);
        siteheader.openCollapse();
        siteheader._onHeaderResized();
        expect(document.documentElement.style.getPropertyValue('--ksg-navbar-collapse-max-height'))
            .toBe('584px');

        siteheader.navbarCollapse.getBoundingClientRect
            .mockReturnValue({top: 64, bottom: 400, width: 390, height: 336});

        // Act
        siteheader._onHeaderResized();

        // Assert
        expect(document.documentElement.style.getPropertyValue('--ksg-navbar-collapse-max-height'))
            .toBe('568px');
    });

    it('initNavbarCollapse_givenNoCollapseInTheHeader_doesNothing', () => {
        // Arrange: a header rendered without a main navbar collapse
        document.body.innerHTML = '<div id="site_header" class="ksg-header"></div>';
        const siteheader = new CommonGeneralSiteHeader('siteheader', 'common/general/siteheader', {});
        siteheader.header = document.getElementById('site_header');

        // Act
        siteheader._initNavbarCollapse();
        siteheader._updateNavbarCollapseMaxHeight();

        // Assert
        expect(siteheader.navbarCollapse).toBeNull();
        expect(document.documentElement.style.getPropertyValue('--ksg-navbar-collapse-max-height'))
            .toBe('');
    });
});

describe('installHeaderImageFallback', () => {
    /**
     * jsdom loads no images, so whether one has already failed is whatever the test says.
     *
     * @param {HTMLImageElement} image
     * @param {boolean} failed
     */
    function setLoadState(image, failed) {
        Object.defineProperty(image, 'complete', {configurable: true, get: () => true});
        Object.defineProperty(image, 'naturalWidth', {configurable: true, get: () => (failed ? 0 : 160)});
    }

    function makeHeader() {
        document.body.innerHTML = `
            <header id="site_header">
                <img id="opted_in" src="http://test/gruuls_lair.webp" alt="" data-image-fallback/>
                <img id="opted_out" src="http://test/logo.webp" alt="Keystone.guru"/>
            </header>`;
        setLoadState(document.getElementById('opted_in'), false);
        setLoadState(document.getElementById('opted_out'), false);

        return document.getElementById('site_header');
    }

    it('error_givenAnOptedInImage_swapsInTheFallback', () => {
        // Arrange
        const header = makeHeader();
        installHeaderImageFallback(header);
        const image = document.getElementById('opted_in');

        // Act
        image.dispatchEvent(new Event('error'));

        // Assert
        expect(image.getAttribute('src')).toBe(HEADER_IMAGE_FALLBACK_SRC);
    });

    it('error_givenAnImageThatDidNotOptIn_leavesItAlone', () => {
        // Arrange
        const header = makeHeader();
        installHeaderImageFallback(header);
        const image = document.getElementById('opted_out');

        // Act
        image.dispatchEvent(new Event('error'));

        // Assert
        expect(image.getAttribute('src')).toBe('http://test/logo.webp');
    });

    it('error_givenAnOptedInImageWhoseSrcChangedLater_swapsInTheFallbackAgain', () => {
        // Arrange - the dungeon strip readout swaps its image on every hover
        const header = makeHeader();
        installHeaderImageFallback(header);
        const image = document.getElementById('opted_in');
        image.dispatchEvent(new Event('error'));
        image.src = 'http://test/magtheridons_lair.webp';

        // Act
        image.dispatchEvent(new Event('error'));

        // Assert
        expect(image.getAttribute('src')).toBe(HEADER_IMAGE_FALLBACK_SRC);
    });

    it('install_givenAnOptedInImageThatAlreadyFailed_swapsInTheFallback', () => {
        // Arrange
        const header = makeHeader();
        setLoadState(document.getElementById('opted_in'), true);

        // Act
        installHeaderImageFallback(header);

        // Assert
        expect(document.getElementById('opted_in').getAttribute('src')).toBe(HEADER_IMAGE_FALLBACK_SRC);
    });

    it('install_givenAnOptedInImageWithoutASrc_leavesIt', () => {
        // Arrange - an image whose src is set later reports complete with no width until then
        const header = makeHeader();
        const image  = document.getElementById('opted_in');
        image.removeAttribute('src');
        setLoadState(image, true);

        // Act
        installHeaderImageFallback(header);

        // Assert
        expect(image.hasAttribute('src')).toBe(false);
    });

    it('install_givenAnOptedInImageThatLoaded_keepsIt', () => {
        // Arrange
        const header = makeHeader();

        // Act
        installHeaderImageFallback(header);

        // Assert
        expect(document.getElementById('opted_in').getAttribute('src')).toBe('http://test/gruuls_lair.webp');
    });
});

describe('installSkipLink', () => {
    afterEach(() => {
        document.body.innerHTML = '';
        history.replaceState(null, '', '/');
    });

    it('click_givenATargetOnThePage_focusesItWithoutNavigatingToTheFragment', () => {
        // Arrange
        document.body.innerHTML = `
            <a class="skip_link" href="#main_content">Skip to content</a>
            <header><a href="/">Logo</a></header>
            <div id="main_content" tabindex="-1"></div>`;
        const skipLink = document.querySelector('.skip_link');
        installSkipLink(skipLink);
        const historyLength = history.length;

        // Act
        const event = new MouseEvent('click', {bubbles: true, cancelable: true});
        skipLink.dispatchEvent(event);

        // Assert
        expect(document.activeElement).toBe(document.getElementById('main_content'));
        expect(event.defaultPrevented).toBe(true);
        expect(location.hash).toBe('');
        expect(history.length).toBe(historyLength);
    });

    it('click_givenNoTargetOnThePage_leavesTheLinkToTheBrowser', () => {
        // Arrange
        document.body.innerHTML = '<a class="skip_link" href="#main_content">Skip to content</a>';
        const skipLink = document.querySelector('.skip_link');
        installSkipLink(skipLink);

        // Act
        const event = new MouseEvent('click', {bubbles: true, cancelable: true});
        skipLink.dispatchEvent(event);

        // Assert
        expect(event.defaultPrevented).toBe(false);
    });
});
