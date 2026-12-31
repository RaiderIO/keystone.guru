import {TeamEditTabsOverview} from './overview.ts';

const PAGE = '/team/abc-club';
const OPTIONS = {
    overviewUrl: '/ajax/team/abc/overview',
    assignedRouteUrl: '/ajax/team/abc/assignedroute',
    tabSelector: '#overview_tab',
    rootSelector: '#team_overview',
    statusSelector: '#team_overview_status',
    contentSelector: '.team_overview_content',
    choiceSelector: '.team_overview_choice',
    levelsSelector: '.team_overview_levels',
    answerSelector: '#team_overview_answer',
    answerHeadingSelector: '#team_overview_answer h2',
    addRoutesSelector: '.team_overview_add_routes',
    headerAddRoutesSelector: '#add_route_btn',
    assignSelector: '.team_overview_assign',
    continueSelector: '.team_overview_continue',
    dialogSelector: '#team_assign_modal',
};

/**
 * @param {number} level
 * @returns {string} The content of the overview for that level
 */
function content(level) {
    const levels = [5, 6, 7].map(choice =>
        `<li><a id="level_${choice}" class="team_overview_choice" href="${PAGE}?level=${choice}"${choice === level ? ' aria-current="true"' : ''}>${choice}</a></li>`);

    return `<div class="team_overview_content" data-url="${PAGE}?level=${level}" data-context='{"lineup":null,"assignedRoutes":[]}'>
        <ul class="team_overview_levels">${levels.join('')}</ul>
        <section id="team_overview_answer" tabindex="-1"><h2>Level ${level}</h2></section>
        <button class="team_overview_add_routes"></button>
        <button id="continue_3" class="team_overview_continue" data-assigned-route-id="3"></button>
        <button id="assign_1" class="team_overview_assign" data-public-key="key" data-title="Route" data-level-min="6" data-level-max="8"></button>
    </div>`;
}

describe('TeamEditTabsOverview', () => {
    let previousGlobals;
    let requests;
    let tabShow;
    let overview;
    let popStateListener;

    beforeEach(() => {
        previousGlobals = {$: globalThis.$, bootstrap: globalThis.bootstrap, isMobile: globalThis.isMobile};
        const jQuery = require('jquery');
        globalThis.$ = jQuery;
        globalThis.isMobile = () => true;
        tabShow = vi.fn();
        globalThis.bootstrap = {
            Tab: {
                getOrCreateInstance: tab => ({
                    show: () => {
                        tabShow(tab.id);
                        showTab(tab.id);
                    },
                }),
            },
            Tooltip: {getInstance: () => null, getOrCreateInstance: () => ({})},
            Modal: {getOrCreateInstance: () => ({show: vi.fn(), hide: vi.fn()})},
        };
        Element.prototype.scrollIntoView = vi.fn();
        globalThis.matchMedia = () => ({matches: false});

        requests = [];
        vi.spyOn(jQuery, 'ajax').mockImplementation(settings => {
            const request = {
                settings,
                abort: vi.fn(() => {
                    settings.error(request, 'abort', 'abort');
                    settings.complete(request, 'abort');
                }),
                succeed: html => {
                    settings.success(html);
                    settings.complete(request, 'success');
                },
            };
            requests.push(request);

            return request;
        });

        history.replaceState(null, '', PAGE);
        document.body.innerHTML = `
            <a id="overview_tab" class="active" data-bs-toggle="tab" href="#overview"></a><a id="routes_tab" data-bs-toggle="tab" href="#routes"></a>
            <button id="add_route_btn"></button>
            <div id="team_overview" aria-busy="false">${content(5)}</div><div id="team_overview_status"></div>`;
        const addEventListener = vi.spyOn(window, 'addEventListener');
        overview = new TeamEditTabsOverview('team_edit_overview', 'team/edittabs/overview', OPTIONS);
        overview.activate();
        popStateListener = addEventListener.mock.calls.find(([type]) => type === 'popstate')[1];
    });

    afterEach(() => {
        window.removeEventListener('popstate', popStateListener);
        vi.unstubAllGlobals();
        Object.assign(globalThis, previousGlobals);
        delete Element.prototype.scrollIntoView;
        delete globalThis.matchMedia;
        document.body.innerHTML = '';
        history.replaceState(null, '', '/');
    });

    /**
     * @param {string} selector
     * @param {MouseEventInit} options
     * @returns {boolean} Whether the browser follows the link
     */
    function click(selector, options = {}) {
        const event = new MouseEvent('click', {bubbles: true, cancelable: true, ...options});
        // jsdom cannot navigate
        document.addEventListener('click', clickEvent => {
            clickEvent.isFollowed = !clickEvent.defaultPrevented;
            clickEvent.preventDefault();
        }, {once: true});
        document.querySelector(selector).dispatchEvent(event);

        return event.isFollowed;
    }

    /**
     * What Bootstrap and team/edit do: nothing for the tab that is shown already, else the tab gets in the address.
     *
     * @param {string} id
     */
    function showTab(id) {
        const tab = document.getElementById(id);
        if (tab.classList.contains('active')) {
            return;
        }

        document.querySelectorAll('[data-bs-toggle="tab"]').forEach(other => other.classList.toggle('active', other === tab));
        history.replaceState(null, '', tab.getAttribute('href'));
        $(tab).trigger('shown.bs.tab');
    }

    /**
     * @returns {string[]}
     */
    function chosen() {
        return [...document.querySelectorAll('[aria-current]')].map(choice => choice.id);
    }

    it('showLineup_givenANewLineup_showsItForTheSameLevelAndPutsItInTheAddress', () => {
        // Act
        overview.showLineup(9);
        requests[0].succeed(content(5).replace(`${PAGE}?level=5" data-context`, `${PAGE}?level=5&amp;lineup=9" data-context`));

        // Assert
        expect(requests[0].settings.url).toBe(`${OPTIONS.overviewUrl}?level=5&lineup=9`);
        expect(location.search).toBe('?level=5&lineup=9');
    });

    it('activate_givenAnAddressWithoutAChoice_putsWhatIsShownInTheAddress', () => {
        // Assert
        expect(location.search).toBe('?level=5');
        expect(requests).toHaveLength(0);
    });

    it('choice_givenAClick_showsItsAnswerAndAddsItToTheHistory', () => {
        // Arrange
        const pushState = vi.spyOn(history, 'pushState');
        document.querySelector('#level_7').focus();

        // Act
        const isFollowed = click('#level_7');
        const whileLoading = [chosen(), document.querySelector('#team_overview').getAttribute('aria-busy'), location.search];
        requests[0].succeed(content(7));

        // Assert
        expect(isFollowed).toBe(false);
        expect(requests[0].settings.url).toBe('/ajax/team/abc/overview?level=7');
        expect(whileLoading).toEqual([['level_7'], 'true', '?level=5']);
        expect(chosen()).toEqual(['level_7']);
        expect(document.querySelector('#team_overview').getAttribute('aria-busy')).toBe('false');
        expect(pushState).toHaveBeenCalledTimes(1);
        expect(location.search).toBe('?level=7');
        expect(document.querySelector('#team_overview_status').textContent).toBe('Level 7');
        expect(document.activeElement.id).toBe('level_7');
    });

    it('choice_givenAModifierKey_leavesTheLinkToTheBrowser', () => {
        // Act
        const isFollowed = click('#level_7', {ctrlKey: true});

        // Assert
        expect(isFollowed).toBe(true);
        expect(requests).toHaveLength(0);
    });

    it('choice_givenAnotherOneBeforeTheAnswer_showsOnlyTheLast', () => {
        // Arrange
        click('#level_6');

        // Act
        click('#level_7');
        const whileLoading = chosen();
        requests[1].succeed(content(7));

        // Assert
        expect(requests[0].abort).toHaveBeenCalledTimes(1);
        expect(whileLoading).toEqual(['level_7']);
        expect(location.search).toBe('?level=7');
    });

    it('choice_givenItsAnswerFails_saysSoAndMarksTheShownOneAgain', () => {
        // Arrange
        vi.stubGlobal('defaultAjaxErrorFn', vi.fn());
        click('#level_7');

        // Act
        requests[0].settings.error({status: 500}, 'error', '');
        requests[0].settings.complete(requests[0], 'error');

        // Assert
        expect(defaultAjaxErrorFn).toHaveBeenCalledTimes(1);
        expect(chosen()).toEqual(['level_5']);
        expect(document.querySelector('#team_overview').getAttribute('aria-busy')).toBe('false');
    });

    it('choice_givenTheShownOneAgain_staysThere', () => {
        // Arrange
        click('#level_6');

        // Act
        click('#level_5');

        // Assert
        expect(requests).toHaveLength(1);
        expect(requests[0].abort).toHaveBeenCalledTimes(1);
        expect(chosen()).toEqual(['level_5']);
    });

    it('popstate_givenAnEarlierChoice_showsIt', () => {
        // Arrange
        const pushState = vi.spyOn(history, 'pushState');
        history.replaceState(null, '', `${PAGE}?level=6`);

        // Act
        window.dispatchEvent(new PopStateEvent('popstate'));
        requests[0]?.succeed(content(6));

        // Assert
        expect(requests.map(request => request.settings.url)).toEqual(['/ajax/team/abc/overview?level=6']);
        expect(chosen()).toEqual(['level_6']);
        expect(pushState).not.toHaveBeenCalled();
    });

    it('popstate_givenAnEarlierChoiceFromAnotherTab_showsItOnTheOverviewTab', () => {
        // Arrange
        click('#level_6');
        requests[0].succeed(content(6));
        showTab('routes_tab');
        history.replaceState(null, '', `${PAGE}?level=5`);

        // Act
        window.dispatchEvent(new PopStateEvent('popstate'));
        requests.slice(1).forEach(request => request.succeed(content(parseInt(request.settings.url.slice(-1)))));

        // Assert
        expect(tabShow).toHaveBeenCalledExactlyOnceWith('overview_tab');
        expect(requests.slice(1).map(request => request.settings.url)).toEqual(['/ajax/team/abc/overview?level=5']);
        expect(chosen()).toEqual(['level_5']);
        expect(location.search + location.hash).toBe('?level=5#overview');
    });

    it('popstate_givenAnEarlierChoiceMadeBeforeAnotherTab_showsThatTab', () => {
        // Arrange
        history.replaceState(null, '', `${PAGE}?level=6#routes`);

        // Act
        window.dispatchEvent(new PopStateEvent('popstate'));
        const requestsWhileHidden = requests.length;
        showTab('overview_tab');

        // Assert
        expect(tabShow).toHaveBeenCalledExactlyOnceWith('routes_tab');
        expect(requestsWhileHidden).toBe(0);
        expect(requests.map(request => request.settings.url)).toEqual(['/ajax/team/abc/overview?level=6']);
    });

    it('popstate_givenTheShownChoice_dropsTheOneOnItsWay', () => {
        // Arrange
        click('#level_6');

        // Act
        window.dispatchEvent(new PopStateEvent('popstate'));

        // Assert
        expect(requests).toHaveLength(1);
        expect(requests[0].abort).toHaveBeenCalledTimes(1);
    });

    it('tab_givenAnotherLineupInTheAddress_loadsThatLineup', () => {
        // Arrange - what choosing a lineup on the run sheet does
        history.pushState(null, '', `${PAGE}?lineup=7&level=5#routes`);

        // Act
        $('#overview_tab').trigger('shown.bs.tab');

        // Assert
        expect(requests.map(request => request.settings.url)).toEqual(['/ajax/team/abc/overview?lineup=7&level=5']);
    });

    it('tab_givenItIsShownAgain_loadsWhatChangedElsewhere', () => {
        // Act
        $('#overview_tab').trigger('shown.bs.tab');
        requests[0]?.succeed(content(5).replace('Level 5', 'Level 5, changed'));

        // Assert
        expect(requests.map(request => request.settings.url)).toEqual(['/ajax/team/abc/overview?level=5']);
        expect(document.querySelector('#team_overview_answer').textContent).toBe('Level 5, changed');
    });

    it('reload_givenAnotherTabIsShown_leavesTheAddressAndLoadsItOnceTheOverviewIsShown', () => {
        // Arrange - the run sheet put another lineup in the address
        showTab('routes_tab');
        history.replaceState(null, '', `${PAGE}?level=7#routes`);

        // Act
        overview.reload();
        requests.slice().forEach(request => request.succeed(content(5)));
        const whileHidden = [requests.length, location.search];
        showTab('overview_tab');

        // Assert
        expect(whileHidden).toEqual([0, '?level=7']);
        expect(requests.map(request => request.settings.url)).toEqual(['/ajax/team/abc/overview?level=7']);
    });

    it('choice_givenAnotherTabIsShownBeforeTheAnswer_leavesTheAddress', () => {
        // Arrange
        click('#level_7');
        showTab('routes_tab');

        // Act
        requests[0].succeed(content(7));

        // Assert
        expect(location.search + location.hash).toBe('?level=5#routes');
    });

    it('addRoutes_givenAClick_opensTheDrawerOfTheHeader', () => {
        // Arrange
        const opened = vi.fn();
        document.querySelector('#add_route_btn').addEventListener('click', opened);

        // Act
        click('.team_overview_add_routes');

        // Assert
        expect(opened).toHaveBeenCalledTimes(1);
    });

    it('assign_givenAClick_opensTheDialogAndGetsTheFocusBack', () => {
        // Arrange
        const open = vi.spyOn(overview._dialog, 'open').mockImplementation(() => undefined);

        // Act
        click('#assign_1');
        overview._dialog._options.onHidden();

        // Assert
        expect(open).toHaveBeenCalledExactlyOnceWith(
            {publicKey: 'key', title: 'Route', levels: {min: 6, max: 8}, assignedRouteId: null},
            {lineup: null, assignedRoutes: []},
        );
        expect(document.activeElement.id).toBe('assign_1');
    });

    it('focus_givenTheButtonIsGone_goesToTheAnswer', () => {
        // Act
        overview._focus('assign_2');

        // Assert
        expect(document.activeElement.id).toBe('team_overview_answer');
    });

    it('continue_givenAnotherButtonForTheSameAssignedRoute_sendsOneRequestAndDisablesBoth', () => {
        // Arrange
        document.body.insertAdjacentHTML('beforeend', '<button id="elsewhere_3" class="team_overview_continue" data-assigned-route-id="3"></button>');
        const elsewhere = document.querySelector('#elsewhere_3');

        // Act
        click('#continue_3');
        const isDisabled = elsewhere.disabled;
        elsewhere.remove();
        // Another key level was chosen in the meantime
        document.querySelector('#team_overview').innerHTML = content(6);
        click('#continue_3');

        // Assert
        expect(isDisabled).toBe(true);
        expect(requests).toHaveLength(1);
    });

    it('continue_givenARefusal_letsTheNextClickThrough', () => {
        // Arrange
        globalThis.Noty = class {
            show() {
                return this;
            }
        };

        try {
            click('#continue_3');
            requests[0].settings.error({status: 422}, 'error');
            requests[0].settings.complete({}, 'error');

            // Act
            click('#continue_3');

            // Assert
            expect(requests.filter(request => request.settings.type === 'POST')).toHaveLength(2);
        } finally {
            delete globalThis.Noty;
        }
    });

    it('continue_givenACopyThatDoesLess_showsTheNumbersAndALinkToItUntilClosed', () => {
        // Arrange
        const shown = [];
        globalThis.Noty = class {
            constructor(options) {
                shown.push(options);
            }

            show() {
                return this;
            }
        };
        vi.spyOn(globalThis.lang, 'get').mockImplementation((key, replacements) => `${key}${replacements ? JSON.stringify(replacements) : ''}`);

        try {
            // Act
            click('#continue_3');
            requests[0].settings.success({data: {loss: {
                original_enemy_count: 64,
                enemy_count: 61,
                original_enemy_forces_percentage: 100,
                enemy_forces_percentage: 96,
                edit_url: '/route/dungeon/key"/title/edit',
            }}});

            // Assert
            expect(shown).toHaveLength(1);
            expect(shown[0].timeout).toBe(false);
            expect(shown[0].text).toContain('js.team_assign_continued js.team_assign_continued_with_loss{"enemies":61,"originalEnemies":64,"forces":96,"originalForces":100}');
            expect(shown[0].text).toContain('href="/route/dungeon/key&quot;/title/edit">js.team_assign_open_copy</a>');
        } finally {
            delete globalThis.Noty;
        }
    });

    it('continue_givenACopyThatIsNotComplete_showsTheMessageAndALinkToItUntilClosed', () => {
        // Arrange
        const shown = [];
        globalThis.Noty = class {
            constructor(options) {
                shown.push(options);
            }

            show() {
                return this;
            }
        };

        try {
            // Act
            click('#continue_3');
            requests[0].settings.error({status: 422, responseJSON: {message: 'Kill <b>', edit_url: '/route/dungeon/key/title/edit'}}, 'error');

            // Assert
            expect(shown).toHaveLength(1);
            expect(shown[0]).toMatchObject({type: 'error', timeout: false});
            expect(shown[0].text).toMatch(/Kill &lt;b&gt; <a [^>]*href="\/route\/dungeon\/key\/title\/edit">/);
        } finally {
            delete globalThis.Noty;
        }
    });

    it.each([
        ['success', null, 'The copy'],
        ['refusal', {status: 409, responseJSON: {message: 'Somebody else was first'}}, 'Somebody else was first'],
        ['missing assigned route', {status: 404, responseJSON: {message: 'No TeamAssignedRoute 3'}}, '</i> js.team_assign_gone'],
    ])('continue_givenA%s_saysSoAndReloadsWithTheFocusOnTheAnswer', (outcome, refusal, expected) => {
        // Arrange
        const noty = vi.fn();
        const previousNoty = globalThis.Noty;
        globalThis.Noty = class {
            constructor(options) {
                noty(options.text);
            }

            show() {
                return this;
            }
        };
        vi.spyOn(globalThis.lang, 'get').mockImplementation(key => key === 'js.team_assign_continued' ? 'The copy' : key);
        document.querySelector('#continue_3').focus();

        try {
            // Act
            click('#continue_3');
            click('#continue_3');
            const {settings} = requests[0];
            if (refusal === null) {
                settings.success({data: {loss: null}});
            } else {
                settings.error(refusal, 'error');
            }
            settings.complete({}, outcome);
            requests[1].succeed(content(5).replace('id="continue_3"', ''));

            // Assert
            expect(requests.map(request => [request.settings.type ?? 'GET', request.settings.url])).toEqual([
                ['POST', '/ajax/team/abc/assignedroute/3/continue'],
                ['GET', '/ajax/team/abc/overview?level=5'],
            ]);
            expect(noty).toHaveBeenCalledTimes(1);
            expect(noty.mock.calls[0][0]).toContain(expected);
            expect(document.activeElement.id).toBe('team_overview_answer');
        } finally {
            globalThis.Noty = previousNoty;
        }
    });
});
