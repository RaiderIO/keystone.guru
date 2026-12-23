// Regression coverage for #3967: the pull workbench's kill-area button tooltip text getting
// permanently stuck on whichever title it showed first (e.g. "Add kill area"), never updating to
// "Remove kill area" and back no matter how many times _initKillAreaButton() re-sets the `title`
// attribute and calls refreshTooltips().
//
// Real jQuery and the real `bootstrap` package against jsdom, like
// enemyvisual.circlemenu.test.js - the bug lives entirely inside Bootstrap 5's own
// Tooltip#dispose()/_fixTitle() interaction, which a hand-rolled Tooltip stub would not exercise.
import {refreshTooltips, toggleTooltips} from './app.ts';
global.$ = global.jQuery = require('jquery');
global.bootstrap = require('bootstrap');
global.isMobile = () => false;

describe('refreshTooltips (#3967)', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    test('refreshTooltips_givenTheTitleChangedSinceTheLastRefresh_showsTheNewTitle', () => {
        // Arrange: an element with a tooltip already initialized once, exactly like
        // _initKillAreaButton() does on the first editPull() for a page.
        document.body.innerHTML = '<div id="target" data-bs-toggle="tooltip" title="Add kill area"></div>';
        const $target = $('#target');
        refreshTooltips($target);
        expect(bootstrap.Tooltip.getInstance($target[0])._getTitle()).toBe('Add kill area');

        // Act: the kill zone now has a kill area, so _initKillAreaButton() sets the new title and
        // refreshes again
        $target.attr('title', 'Remove kill area');
        refreshTooltips($target);

        // Assert: the tooltip must reflect the new title, not stay frozen on the first one it ever saw
        expect(bootstrap.Tooltip.getInstance($target[0])._getTitle()).toBe('Remove kill area');
    });

    test('refreshTooltips_givenTheTitleTogglesBackAndForth_alwaysShowsTheCurrentTitle', () => {
        // Arrange
        document.body.innerHTML = '<div id="target" data-bs-toggle="tooltip" title="Add kill area"></div>';
        const $target = $('#target');

        // Act / Assert: add -> remove -> add, mirroring repeatedly toggling the kill area button
        refreshTooltips($target);
        expect(bootstrap.Tooltip.getInstance($target[0])._getTitle()).toBe('Add kill area');

        $target.attr('title', 'Remove kill area');
        refreshTooltips($target);
        expect(bootstrap.Tooltip.getInstance($target[0])._getTitle()).toBe('Remove kill area');

        $target.attr('title', 'Add kill area');
        refreshTooltips($target);
        expect(bootstrap.Tooltip.getInstance($target[0])._getTitle()).toBe('Add kill area');
    });

    test('refreshTooltips_givenTheTitleDidNotChange_stillShowsTheSameTitle', () => {
        // Arrange: e.g. the workbench re-renders other buttons and calls the global
        // no-arg refreshTooltips(), which sweeps every [data-bs-toggle="tooltip"] element on the
        // page - including ones whose title never changed since they were first initialized.
        document.body.innerHTML = '<div id="target" data-bs-toggle="tooltip" title="Static tip"></div>';
        const $target = $('#target');
        refreshTooltips($target);
        expect(bootstrap.Tooltip.getInstance($target[0])._getTitle()).toBe('Static tip');

        // Act: refresh again without touching `title` at all
        refreshTooltips($target);

        // Assert: still showing its one and only title, not silently emptied
        expect(bootstrap.Tooltip.getInstance($target[0])._getTitle()).toBe('Static tip');
    });

    test('refreshTooltips_givenAMobileDevice_createsNoTooltip', () => {
        // Arrange
        document.body.innerHTML = '<div id="target" data-bs-toggle="tooltip" title="Add kill area"></div>';
        const $target = $('#target');
        global.isMobile = () => true;

        try {
            // Act
            refreshTooltips($target);
        } finally {
            global.isMobile = () => false;
        }

        // Assert
        expect(bootstrap.Tooltip.getInstance($target[0])).toBeNull();
        expect($target.attr('title')).toBe('Add kill area');
    });

    test('refreshTooltips_givenNoElement_initializesEveryTooltipElementOnThePage', () => {
        // Arrange
        document.body.innerHTML = '<div id="first" data-bs-toggle="tooltip" title="First"></div>' +
            '<div id="second" data-tooltip="tooltip" title="Second"></div>' +
            '<div id="plain" title="Plain"></div>';

        // Act
        refreshTooltips();

        // Assert
        expect(bootstrap.Tooltip.getInstance(document.getElementById('first'))?._getTitle()).toBe('First');
        expect(bootstrap.Tooltip.getInstance(document.getElementById('second'))?._getTitle()).toBe('Second');
        expect(bootstrap.Tooltip.getInstance(document.getElementById('plain'))).toBeNull();
    });
});

describe('refreshTooltips and the aria-label', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    function makeTarget(attributes, content = '<i></i>') {
        document.body.innerHTML = `<div id="target" data-bs-toggle="tooltip" ${attributes}>${content}</div>`;
        refreshTooltips();

        return document.getElementById('target');
    }

    function refreshWithTitle(target, title) {
        target.setAttribute('title', title);
        refreshTooltips();
    }

    test('refreshTooltips_givenANewTitle_updatesTheLabelBootstrapSet', () => {
        // Arrange
        const target = makeTarget('title="Too few"');
        expect(target.getAttribute('aria-label')).toBe('Too few');

        // Act
        refreshWithTitle(target, 'Too many');

        // Assert
        expect(target.getAttribute('aria-label')).toBe('Too many');
    });

    test('refreshTooltips_givenAnEmptyTitle_removesTheLabelBootstrapSet', () => {
        // Arrange
        const target = makeTarget('title="Too few"');
        expect(target.getAttribute('aria-label')).toBe('Too few');

        // Act
        refreshWithTitle(target, '');

        // Assert
        expect(target.hasAttribute('aria-label')).toBe(false);
    });

    test('refreshTooltips_givenANewTitleAfterAnEmptyOne_setsTheLabelAgain', () => {
        // Arrange
        const target = makeTarget('title="Too few"');
        refreshWithTitle(target, '');

        // Act
        refreshWithTitle(target, 'Too many');

        // Assert
        expect(target.getAttribute('aria-label')).toBe('Too many');
    });

    test.each(['Too many', ''])('refreshTooltips_givenALabelOfThePagesOwnAndTitle%j_keepsTheLabel', (title) => {
        // Arrange
        const target = makeTarget('title="Too few" aria-label="Enemy forces"');

        // Act
        refreshWithTitle(target, title);

        // Assert
        expect(target.getAttribute('aria-label')).toBe('Enemy forces');
    });

    test('refreshTooltips_givenAnElementWithText_setsNoLabel', () => {
        // Arrange
        const target = makeTarget('title="Too few"', '196/198');

        // Act
        refreshWithTitle(target, 'Too many');

        // Assert
        expect(target.hasAttribute('aria-label')).toBe(false);
    });
});

describe('refreshTooltips while a tooltip is on screen', () => {
    // An error in a DOM event listener never reaches the code that dispatched the event, only the window
    let uncaughtErrors;
    const onError = (event) => {
        event.preventDefault();
        uncaughtErrors.push(event.error.message);
    };

    beforeEach(() => {
        vi.useFakeTimers();
        uncaughtErrors = [];
        window.addEventListener('error', onError);
        document.body.innerHTML = '<div id="target" data-bs-toggle="tooltip" title="Add kill area"></div>';
        refreshTooltips();
    });

    afterEach(() => {
        vi.runAllTimers();
        vi.useRealTimers();
        window.removeEventListener('error', onError);
        document.body.innerHTML = '';
    });

    const target = () => document.getElementById('target');
    const bubbleTexts = () => [...document.querySelectorAll('.tooltip')].map((bubble) => bubble.textContent);
    const isFadingOut = () => document.querySelector('.tooltip:not(.show)') !== null;

    // Bootstrap starts to show or hide a timer tick after the event, and ends the transition 5 ms later at
    // the earliest: one tick leaves the tooltip mid-fade.
    function fire(type) {
        target().dispatchEvent(new MouseEvent(type, {bubbles: true}));
        vi.advanceTimersByTime(1);
    }

    test('refreshTooltips_givenATooltipFadingOut_throwsNoErrorOnceTheFadeEnds', () => {
        // Arrange
        fire('mouseover');
        vi.runAllTimers();
        fire('mouseout');
        expect(isFadingOut()).toBe(true);

        // Act
        refreshTooltips();
        vi.runAllTimers();

        // Assert
        expect(uncaughtErrors).toEqual([]);
        expect(bubbleTexts()).toEqual([]);
    });

    test('refreshTooltips_givenATooltipHoveredAgainWhileFadingOut_throwsNoErrorOnceTheFadeEnds', () => {
        // Arrange: Bootstrap shows a second bubble, with the first one's hide callback still queued
        fire('mouseover');
        vi.runAllTimers();
        fire('mouseout');
        expect(isFadingOut()).toBe(true);
        fire('mouseover');
        expect(isFadingOut()).toBe(false);

        // Act
        refreshTooltips();
        vi.runAllTimers();

        // Assert
        expect(uncaughtErrors).toEqual([]);
        expect(bubbleTexts()).toEqual([]);
    });

    test('refreshTooltips_givenANewTitleWhileFadingOut_showsTheNewTitleOnTheNextHover', () => {
        // Arrange
        fire('mouseover');
        vi.runAllTimers();
        expect(bubbleTexts()).toEqual(['Add kill area']);
        fire('mouseout');
        target().setAttribute('title', 'Remove kill area');

        // Act
        refreshTooltips();
        fire('mouseover');
        vi.runAllTimers();

        // Assert
        expect(bubbleTexts()).toEqual(['Remove kill area']);
        expect(target().hasAttribute('title')).toBe(false);
    });

    test('refreshTooltips_givenAnEmptyTitle_showsNoTooltipOnTheNextHover', () => {
        // Arrange
        fire('mouseover');
        expect(bubbleTexts()).toEqual(['Add kill area']);
        fire('mouseout');
        target().setAttribute('title', '');

        // Act
        refreshTooltips();
        vi.runAllTimers();
        fire('mouseover');

        // Assert
        expect(bubbleTexts()).toEqual([]);
    });

    test('refreshTooltips_givenANewTitleAfterAnEmptyOne_showsTheNewTitleOnTheNextHover', () => {
        // Arrange
        target().setAttribute('title', '');
        refreshTooltips();
        target().setAttribute('title', 'Remove kill area');

        // Act
        refreshTooltips();
        fire('mouseover');

        // Assert
        expect(bubbleTexts()).toEqual(['Remove kill area']);
    });

    test('refreshTooltips_givenAFocusedElementWithItsTooltipShown_showsItAgainOnTheNextHover', () => {
        // Arrange: focus keeps the tooltip shown, so no mouseout hides it
        target().dispatchEvent(new FocusEvent('focusin', {bubbles: true}));
        vi.runAllTimers();
        expect(bubbleTexts()).toEqual(['Add kill area']);

        // Act
        refreshTooltips();
        vi.runAllTimers();
        const afterRefresh = bubbleTexts();
        fire('mouseover');

        // Assert
        expect(afterRefresh).toEqual([]);
        expect(bubbleTexts()).toEqual(['Add kill area']);
    });

    test('refreshTooltips_givenADisabledTooltip_enablesIt', () => {
        // Arrange
        toggleTooltips(false, $(target()));
        fire('mouseover');
        expect(bubbleTexts()).toEqual([]);
        fire('mouseout');

        // Act
        refreshTooltips();
        fire('mouseover');

        // Assert
        expect(bubbleTexts()).toEqual(['Add kill area']);
    });
});
