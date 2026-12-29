import {TeamEditTabsRunSheet} from './runsheet.ts';

const PAGE = '/team/abc-club';
const OPTIONS = {
    runSheetUrl: '/ajax/team/abc/runsheet',
    overviewInlineId: 'overview',
    tabSelector: '#routes_tab',
    rootSelector: '#team_run_sheet',
    contentSelector: '.team_run_sheet_content',
    lineupSelector: '.lineup',
    rowSelector: '.row',
    gapSelector: 'button.gap',
    toggleSelector: 'button.toggle',
    routesSelector: '.routes',
    routesHeadingSelector: '.heading',
    addRoutesSelector: '.add',
    headerAddRoutesSelector: '#add_route_btn',
    assignSelector: '.assign',
    continueSelector: '.continue',
};

/**
 * @param {string|null} open The slug of the dungeon whose routes are shown
 * @param {boolean} hasGap Whether Beta still has a gap
 * @returns {string}
 */
function content(open = null, hasGap = true) {
    const rows = ['alpha', 'beta'].map(dungeon => `<div class="row" data-dungeon="${dungeon}">
        ${hasGap ? `<button class="gap" id="${dungeon}_gap" data-level-min="10" data-level-max="12"></button>` : ''}
        <button class="toggle" id="${dungeon}_toggle" aria-expanded="${dungeon === open}"></button>
        <div class="routes" ${dungeon === open ? '' : 'hidden'}>${dungeon === open ? '<h4 class="heading" tabindex="-1"></h4><button class="assign" id="assign_1"></button><button class="continue" id="continue_3"></button>' : ''}</div>
    </div>`);

    return `<section class="team_run_sheet_content" data-context='{"lineup":null}'>
        <a class="lineup" id="lineup_7" data-lineup="7" href="${PAGE}?lineup=7#routes"></a><button class="add"></button>${rows.join('')}
    </section>`;
}

describe('TeamEditTabsRunSheet', () => {
    let previousGlobals;
    let requests;
    let overview;
    let popStateListener;

    beforeEach(() => {
        previousGlobals = {$: globalThis.$, bootstrap: globalThis.bootstrap, isMobile: globalThis.isMobile, _inlineManager: globalThis._inlineManager};
        const jQuery = require('jquery');
        globalThis.$ = jQuery;
        globalThis.isMobile = () => true;
        globalThis.bootstrap = {Tooltip: {getInstance: () => null}};
        overview = {openAssignedRouteDialog: vi.fn(), continueAssignedRoute: vi.fn()};
        globalThis._inlineManager = {getInlineCodeById: id => id === 'overview' ? overview : null};

        requests = [];
        vi.spyOn(jQuery, 'ajax').mockImplementation(settings => {
            const request = {
                settings,
                abort: vi.fn(() => settings.complete(request, 'abort')),
                succeed: html => {
                    settings.success(html);
                    settings.complete(request, 'success');
                },
            };
            requests.push(request);

            return request;
        });

        history.replaceState(null, '', `${PAGE}?lineup=5&dungeon=beta&level=9#routes`);
        document.body.innerHTML = `<a id="routes_tab" class="active"></a><button id="add_route_btn"></button>
            <div id="team_run_sheet" aria-busy="false">${content()}</div>`;
        const addEventListener = vi.spyOn(window, 'addEventListener');
        new TeamEditTabsRunSheet('run_sheet', 'team/edittabs/runsheet', OPTIONS).activate();
        popStateListener = addEventListener.mock.calls.find(([type]) => type === 'popstate')[1];
    });

    afterEach(() => {
        window.removeEventListener('popstate', popStateListener);
        vi.restoreAllMocks();
        Object.assign(globalThis, previousGlobals);
        document.body.innerHTML = '';
        history.replaceState(null, '', '/');
    });

    function urls() {
        return requests.map(request => request.settings.url);
    }

    function expanded() {
        return Array.from(document.querySelectorAll('[aria-expanded="true"]')).map(toggle => toggle.id);
    }

    it('toggle_givenAClosedRow_showsItsRoutesAndKeepsTheFocus', () => {
        // Arrange
        document.querySelector('#alpha_toggle').focus();

        // Act
        document.querySelector('#alpha_toggle').click();
        const busy = document.querySelector('#team_run_sheet').getAttribute('aria-busy');
        requests[0].succeed(content('alpha'));

        // Assert
        expect(urls()).toEqual(['/ajax/team/abc/runsheet?lineup=5&dungeon=beta&level=9&open=alpha']);
        expect(busy).toBe('true');
        expect(document.querySelector('#team_run_sheet').getAttribute('aria-busy')).toBe('false');
        expect(expanded()).toEqual(['alpha_toggle']);
        expect(document.activeElement.id).toBe('alpha_toggle');
    });

    it('toggle_givenAnOpenRow_closesItWithoutARequest', () => {
        // Arrange
        document.querySelector('#alpha_toggle').click();
        requests[0].succeed(content('alpha'));

        // Act
        document.querySelector('#alpha_toggle').click();
        $('#routes_tab').trigger('shown.bs.tab');

        // Assert
        expect(expanded()).toEqual([]);
        expect(document.querySelector('[data-dungeon="alpha"] .routes').hidden).toBe(true);
        // Only the reload afterwards, which leaves the row closed
        expect(urls().slice(1)).toEqual(['/ajax/team/abc/runsheet?lineup=5&dungeon=beta&level=9']);
    });

    it('gap_givenAClick_asksForItsLevelsAndFocusesTheHeading', () => {
        // Act
        document.querySelector('#beta_gap').click();
        requests[0].succeed(content('beta'));

        // Assert
        expect(urls()).toEqual(['/ajax/team/abc/runsheet?lineup=5&dungeon=beta&level=9&open=beta&open_min=10&open_max=12']);
        expect(document.activeElement.className).toBe('heading');
    });

    it('lineup_givenAClick_putsItInTheAddressAndKeepsTheRowOpen', () => {
        // Arrange
        document.querySelector('#alpha_toggle').click();
        requests[0].succeed(content('alpha'));

        // Act
        document.querySelector('#lineup_7').click();
        const searchWhileLoading = location.search;
        requests[1].succeed(content('alpha'));

        // Assert
        expect(urls()[1]).toBe('/ajax/team/abc/runsheet?lineup=7&dungeon=beta&level=9&open=alpha');
        expect(searchWhileLoading).toBe('?lineup=5&dungeon=beta&level=9');
        expect(location.search + location.hash).toBe('?lineup=7&dungeon=beta&level=9#routes');
    });

    it('lineup_givenAClickWithCtrl_leavesItToTheBrowser', () => {
        // Arrange
        document.addEventListener('click', clickEvent => clickEvent.preventDefault(), {once: true});

        // Act
        document.querySelector('#lineup_7').dispatchEvent(new MouseEvent('click', {bubbles: true, cancelable: true, ctrlKey: true}));

        // Assert
        expect(requests).toHaveLength(0);
    });

    it.each([
        [true, 1],
        [false, 0],
    ])('popState_givenTheTabIsShown%s_loadsTheLineupOfTheAddress', (isShown, expected) => {
        // Arrange
        document.querySelector('#routes_tab').classList.toggle('active', isShown);

        // Act
        window.dispatchEvent(new PopStateEvent('popstate'));

        // Assert
        expect(requests).toHaveLength(expected);
    });

    it('assign_givenTheGapIsFilled_reloadsTheRowWithoutTheGapAndFocusesItsToggle', () => {
        // Arrange
        document.querySelector('#beta_gap').click();
        requests[0].succeed(content('beta'));
        document.querySelector('#assign_1').click();
        const [button, context, callbacks] = overview.openAssignedRouteDialog.mock.calls[0];

        // Act
        callbacks.onChanged();
        requests[1].succeed(content('beta', false).replace('assign_1', 'assign_2'));
        callbacks.onHidden();

        // Assert
        expect(button.id).toBe('assign_1');
        expect(context).toBe('{"lineup":null}');
        expect(urls()[1]).toBe('/ajax/team/abc/runsheet?lineup=5&dungeon=beta&level=9&open=beta');
        expect(document.activeElement.id).toBe('beta_toggle');
    });

    it('addRoutes_givenAClick_opensTheDrawerOfTheHeader', () => {
        // Arrange
        const opened = vi.fn();
        document.querySelector('#add_route_btn').addEventListener('click', opened);

        // Act
        document.querySelector('.add').click();

        // Assert
        expect(opened).toHaveBeenCalledTimes(1);
    });

    it('continue_givenAClick_leavesItToTheOverviewAndReloadsTheOpenRow', () => {
        // Arrange
        document.querySelector('#beta_toggle').click();
        requests[0].succeed(content('beta'));

        // Act
        document.querySelector('#continue_3').click();
        const [button, onChanged] = overview.continueAssignedRoute.mock.calls[0];
        onChanged();

        // Assert
        expect(button.id).toBe('continue_3');
        expect(urls()[1]).toBe('/ajax/team/abc/runsheet?lineup=5&dungeon=beta&level=9&open=beta');
    });
});
