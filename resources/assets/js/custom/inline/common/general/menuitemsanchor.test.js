// ---------------------------------------------------------------------------
// CommonGeneralMenuItemsAnchor uses `$` (jQuery) and `bootstrap` at runtime. To
// exercise activate() in isolation:
//
//   1. Use REAL jQuery (the shared test/setup.js stub is a no-op object that
//      would not actually bind the click handler under test).
//   2. Stub `bootstrap.Tab` so the on-load anchor block does not throw.
// ---------------------------------------------------------------------------
import {InlineCode} from '../../inlinecode.ts';
import {CommonGeneralMenuItemsAnchor} from './menuitemsanchor.js';

globalThis.$ = require('jquery');

/**
 * The ids of the tab triggers shown through `bootstrap.Tab`, in order.
 *
 * @type {string[]}
 */
let shownTabs = [];
globalThis.bootstrap = {
    Tab: {
        getOrCreateInstance: (element) => ({
            show() {
                shownTabs.push(element?.getAttribute('href') ?? null);
            },
        }),
    },
};

function buildTabbedDom() {
    document.body.innerHTML = `
        <ul class="nav flex-column nav-pills">
            <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#profile" role="tab">Profile</a></li>
            <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#account" role="tab">Account</a></li>
        </ul>
        <div class="tab-content">
            <div class="tab-pane active" id="profile"></div>
            <div class="tab-pane" id="account"></div>
        </div>
    `;
}

describe('CommonGeneralMenuItemsAnchor.activate', () => {
    beforeEach(() => {
        shownTabs = [];
    });

    afterEach(() => {
        document.body.innerHTML = '';
        // Reset the fragment so tests do not leak state into each other.
        history.replaceState(undefined, undefined, ' ');
        vi.restoreAllMocks();
    });

    it('activate_givenHashMatchingATab_showsThatTab', () => {
        // Arrange
        buildTabbedDom();
        history.replaceState(undefined, undefined, '#account');
        const getOrCreateInstanceSpy = vi.spyOn(globalThis.bootstrap.Tab, 'getOrCreateInstance');
        const code = new CommonGeneralMenuItemsAnchor('id', 'common/general/menuitemsanchor', {});

        // Act
        code.activate();

        // Assert
        expect(getOrCreateInstanceSpy).toHaveBeenCalledTimes(1);
        expect(getOrCreateInstanceSpy).toHaveBeenCalledWith(document.querySelector('a[href="#account"]'));
    });

    it('activate_givenEmptyHash_doesNotShowALinkWithAnEmptyHref', () => {
        // Arrange: an `a[href=""]` is what an unguarded empty hash would select.
        buildTabbedDom();
        document.body.insertAdjacentHTML('beforeend', '<a href="">Reload</a>');
        expect(window.location.hash).toBe('');
        const getOrCreateInstanceSpy = vi.spyOn(globalThis.bootstrap.Tab, 'getOrCreateInstance');
        const code = new CommonGeneralMenuItemsAnchor('id', 'common/general/menuitemsanchor', {});

        // Act
        code.activate();

        // Assert
        expect(getOrCreateInstanceSpy).not.toHaveBeenCalled();
    });

    it('activate_givenNavLinkClicked_updatesHashWithoutScrolling', () => {
        // Arrange
        buildTabbedDom();
        const replaceStateSpy = vi.spyOn(history, 'replaceState');
        const code = new CommonGeneralMenuItemsAnchor('id', 'common/general/menuitemsanchor', {});
        code.activate();

        // Act
        document.querySelector('a[href="#account"]').click();

        // Assert
        expect(replaceStateSpy).toHaveBeenCalledWith(undefined, undefined, '#account');
        expect(window.location.hash).toBe('#account');
    });

    it('activate_givenNavLinkClicked_doesNotAssignLocationHashDirectly', () => {
        // Arrange: assigning window.location.hash directly is what caused the
        // browser to scroll to the anchored pane; assert the non-scrolling
        // history.replaceState path is used instead.
        buildTabbedDom();
        const replaceStateSpy = vi.spyOn(history, 'replaceState');
        const code = new CommonGeneralMenuItemsAnchor('id', 'common/general/menuitemsanchor', {});
        code.activate();

        const historyLength = history.length;

        // Act
        document.querySelector('a[href="#profile"]').click();

        // Assert
        expect(replaceStateSpy).toHaveBeenCalledTimes(1);
        expect(replaceStateSpy).toHaveBeenCalledWith(undefined, undefined, '#profile');
        expect(history.length).toBe(historyLength);
    });

    it('activate_givenActivatedTwice_updatesTheHashOncePerClick', () => {
        // Arrange
        buildTabbedDom();
        const replaceStateSpy = vi.spyOn(history, 'replaceState');
        const code = new CommonGeneralMenuItemsAnchor('id', 'common/general/menuitemsanchor', {});
        code.activate();
        code.activate();

        // Act
        document.querySelector('a[href="#account"]').click();

        // Assert
        expect(replaceStateSpy).toHaveBeenCalledTimes(1);
    });

    it('activate_givenAHashNamingATab_showsThatTab', () => {
        // Arrange
        buildTabbedDom();
        history.replaceState(undefined, undefined, '#account');
        const code = new CommonGeneralMenuItemsAnchor('id', 'common/general/menuitemsanchor', {});

        // Act
        code.activate();

        // Assert
        expect(shownTabs).toEqual(['#account']);
    });

    it('activate_givenAHashNamingNoTab_showsNoTab', () => {
        // Arrange
        buildTabbedDom();
        history.replaceState(undefined, undefined, '#billing');
        const code = new CommonGeneralMenuItemsAnchor('id', 'common/general/menuitemsanchor', {});

        // Act
        code.activate();

        // Assert
        expect(shownTabs).toEqual([]);
    });

    it('activate_givenAHashInsideATab_showsThatTabAndScrollsThereOnceItIsVisible', () => {
        // Arrange
        buildTabbedDom();
        document.querySelector('#account').innerHTML = '<section id="tags"></section>';
        const section = document.querySelector('#tags');
        section.scrollIntoView = vi.fn();
        history.replaceState(undefined, undefined, '#tags');
        const code = new CommonGeneralMenuItemsAnchor('id', 'common/general/menuitemsanchor', {});

        // Act
        code.activate();
        const scrollsBeforeShown = section.scrollIntoView.mock.calls.length;
        document.querySelector('a[href="#account"]').dispatchEvent(new Event('shown.bs.tab'));

        // Assert
        expect(shownTabs).toEqual(['#account']);
        expect(scrollsBeforeShown).toBe(0);
        expect(section.scrollIntoView).toHaveBeenCalledTimes(1);
    });
});
