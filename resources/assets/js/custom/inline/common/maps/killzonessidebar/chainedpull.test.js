// The chained band of a row and the toggle in the workbench, on the real templates' markup hooks and the real jQuery.
import {KillZone} from '../../../../models/killzone.ts';
import {PullWorkBench} from '../editsidebar/pullworkbench.js';
import {CommonMapsKillZonesSidebar} from '../killzonessidebar.js';
import {RowElementKillZone} from './rowelementkillzone.js';

const fs = require('fs');
const path = require('path');
const jQuery = require('jquery');

describe('chained pull in the sidebar', () => {
    const previous = {};
    let group;
    let map;

    beforeEach(() => {
        ['$', 'getState', 'lang', 'getFormattedPercentage', '_'].forEach((name) => (previous[name] = globalThis[name]));
        globalThis.$ = jQuery;
        jQuery.fn.refreshTooltips = function () {
            return this;
        };
        globalThis._ = require('lodash');
        globalThis.lang = {get: (key) => key};
        globalThis.getState = () => ({getKillZonesNumberStyle: () => null, getSanitizeAllowedDomains: () => []});

        group = {objects: {}, findMapObjectById: (id) => group.objects[id] ?? null, refreshChainedPulls: () => {}};
        map = {
            mapObjectGroupManager: {
                getKillZoneMapObjectGroup: () => group,
                getEnemyMapObjectGroup: () => ({objects: {}}),
            },
        };
        document.body.innerHTML = '';
    });

    afterEach(() => {
        Object.keys(previous).forEach((name) => (globalThis[name] = previous[name]));
        delete jQuery.fn.refreshTooltips;
        document.body.innerHTML = '';
    });

    function addPull(id, index, chained) {
        const killZone = Object.assign(Object.create(KillZone.prototype), {
            id, index, chained, map, enemies: [], description: '', _chainedRevision: 0,
            getEnemyForces: () => 0,
            getShroudedEnemyStacksCumulative: () => 0,
            save: vi.fn(),
        });
        group.objects[id] = killZone;
        $(document.body).append(`<div id="map_killzonessidebar_killzone_${id}" class="map_killzonessidebar_killzone" data-id="${id}"></div>`);

        return killZone;
    }

    function updateRow(killZone) {
        Object.assign(Object.create(RowElementKillZone.prototype), {killZone, map}).updateText();
    }

    const isRowChained = (killZone) => $(`#map_killzonessidebar_killzone_${killZone.id}`).hasClass('chained');

    function openWorkBench(killZone) {
        $(document.body).append(`<div id="map_killzonessidebar_killzone_chained_label">
            <button id="map_killzonessidebar_killzone_chained"></button>
        </div>`);
        const sidebar = {_updatePullTexts: vi.fn()};
        const workBench = Object.assign(Object.create(PullWorkBench.prototype), {killZone, killZonesSidebar: sidebar});
        workBench._initChainedButton();

        return {workBench, sidebar, $button: $('#map_killzonessidebar_killzone_chained')};
    }

    test('updateText_givenChainedPull_joinsItsRowAndDropsTheJoinAgain', () => {
        // Arrange
        addPull(1, 1, false);
        const second = addPull(2, 2, true);

        // Act
        updateRow(second);
        const whileChained = isRowChained(second);
        second.setChained(false);
        updateRow(second);

        // Assert
        expect(whileChained).toBe(true);
        expect(isRowChained(second)).toBe(false);
    });

    test('updateText_givenChainedPullThatBecameTheFirst_hasNoJoin', () => {
        // Arrange
        const first = addPull(1, 1, false);
        const second = addPull(2, 2, true);
        updateRow(second);
        const beforeDelete = isRowChained(second);

        // Act
        delete group.objects[first.id];
        second.setIndex(1);
        updateRow(second);

        // Assert
        expect(beforeDelete).toBe(true);
        expect(isRowChained(second)).toBe(false);
        expect(second.chained).toBe(true);
    });

    test('updateText_givenARowThatIsBeingDragged_marksBothCopiesOfIt', () => {
        // Arrange
        addPull(1, 1, false);
        const second = addPull(2, 2, true);
        $(`#map_killzonessidebar_killzone_2`).clone().addClass('draggable--original').appendTo(document.body);

        // Act
        updateRow(second);

        // Assert
        expect($('[data-id="2"].chained')).toHaveLength(2);
    });

    test('chainedButton_givenClicks_togglesSavesAndTellsTheStateToAssistiveTechnology', () => {
        // Arrange
        addPull(1, 1, false);
        const second = addPull(2, 2, false);
        const {$button, sidebar, workBench} = openWorkBench(second);
        sidebar._updatePullTexts.mockImplementation(() => workBench.refreshChainedButton());
        const pressedBefore = $button.attr('aria-pressed');

        // Act
        $button.trigger('click');
        const chainedAfterOne = second.chained;
        const pressedAfterOne = $button.attr('aria-pressed');
        $button.trigger('click');

        // Assert
        expect([pressedBefore, pressedAfterOne, $button.attr('aria-pressed')]).toEqual(['false', 'true', 'false']);
        expect(chainedAfterOne).toBe(true);
        expect(second.chained).toBe(false);
        expect(second.save).toHaveBeenCalledTimes(2);
    });

    test('chainedButton_givenTheFirstPull_isDisabledAndNotPressedUntilThePullMoves', () => {
        // Arrange
        const first = addPull(1, 1, true);
        const second = addPull(2, 2, false);
        const {$button, workBench} = openWorkBench(first);
        const whileFirst = {disabled: $button.prop('disabled'), pressed: $button.attr('aria-pressed')};

        // Act
        first.setIndex(2);
        second.setIndex(1);
        workBench.refreshChainedButton();

        // Assert
        expect(whileFirst).toEqual({disabled: true, pressed: 'false'});
        expect($button.prop('disabled')).toBe(false);
        expect($button.attr('aria-pressed')).toBe('true');
    });

    test.each([
        ['ARemoteEdit', (first, second) => second.loadRemoteMapObject({chained: false}), {disabled: false, pressed: 'false'}],
        ['ARemoteReorder', (first, second) => {
            first.setIndex(2);
            second.setIndex(1);
        }, {disabled: true, pressed: 'false'}],
        ['ARemoteDelete', (first, second) => {
            delete group.objects[first.id];
            second.setIndex(1);
        }, {disabled: true, pressed: 'false'}],
    ])('updatePullTexts_given%sOfTheOpenPull_refreshesTheToggleInTheWorkbench', (name, change, expected) => {
        // Arrange
        const first = addPull(1, 1, false);
        const second = addPull(2, 2, true);
        second._getAttributes = () => [{name: 'chained', type: 'bool'}];
        second._setInitialized = vi.fn();
        const {$button, workBench} = openWorkBench(second);
        const sidebar = Object.assign(Object.create(CommonMapsKillZonesSidebar.prototype), {
            map,
            pullWorkBench: workBench,
            rowElements: [first, second].map((killZone) => Object.assign(Object.create(RowElementKillZone.prototype), {killZone, map})),
        });
        const pressedBefore = $button.attr('aria-pressed');

        // Act
        change(first, second);
        sidebar._updatePullTexts();

        // Assert
        expect(pressedBefore).toBe('true');
        expect({disabled: $button.prop('disabled'), pressed: $button.attr('aria-pressed')}).toEqual(expected);
    });

    test.each(['edit', 'view'])('rowTemplate_given%sMode_namesTheJoinInTextAndHasNoToggle', (mode) => {
        // Arrange
        const file = path.resolve('resources/assets/js/handlebars', `map_killzonessidebar_killzone_row_${mode}_template.handlebars`);

        // Act
        const $chained = $(fs.readFileSync(file, 'utf8')).find('.map_killzonessidebar_killzone_chained');

        // Assert
        expect($chained).toHaveLength(1);
        expect($chained.find('.visually-hidden').text()).toBe("{{t 'kill_zone_chained_label'}}");
        expect($chained.find('button')).toHaveLength(0);
    });

    describe('while another user edits', () => {
        let sidebar;
        let first;
        let second;

        beforeEach(() => {
            vi.spyOn(console, 'assert').mockImplementation(() => {});
            lang.get = (key, replacements = {}) => `${key} ${replacements.index ?? ''}`.trim();
            $(document.body).append('<div id="pull_sidebar_workbench_header"></div>');

            first = addPull(1, 1, false);
            second = addPull(2, 2, false);
            sidebar = Object.assign(Object.create(CommonMapsKillZonesSidebar.prototype), {
                map: Object.assign(map, {isRefreshingMap: () => false}),
                _getRowElementKillZone: () => null,
                _schedulePullOrder: vi.fn(),
            });
        });

        afterEach(() => {
            vi.restoreAllMocks();
        });

        const headerText = () => $('#pull_sidebar_workbench_header').text();

        test('onKillZoneStateChanged_givenTheOpenPullIsChainedAndMoved_showsBothInTheWorkbenchAtOnce', () => {
            // Arrange
            const {workBench, $button} = openWorkBench(second);
            sidebar.pullWorkBench = workBench;

            // Act
            second.setIndex(3);
            second.chained = true;
            sidebar._onKillZoneStateChanged(second, 'object:changed');

            // Assert
            expect($button.attr('aria-pressed')).toBe('true');
            expect(headerText()).toBe('js.pull_workbench_header_label 3');
        });

        test('onKillZoneStateChanged_givenAnotherPullIsOpen_leavesTheWorkbenchAlone', () => {
            // Arrange
            const {workBench} = openWorkBench(first);
            sidebar.pullWorkBench = workBench;
            workBench.refresh = vi.fn();

            // Act
            sidebar._onKillZoneStateChanged(second, 'object:changed');

            // Assert
            expect(workBench.refresh).not.toHaveBeenCalled();
        });

        test('updatePullTexts_givenAReorder_refreshesThePullNumberOfTheWorkbench', () => {
            // Arrange
            sidebar.pullWorkBench = openWorkBench(second).workBench;
            sidebar._updatePullText = vi.fn();
            first.setIndex(2);
            second.setIndex(1);

            // Act
            sidebar._updatePullTexts();

            // Assert
            expect(headerText()).toBe('js.pull_workbench_header_label 1');
        });
    });
});
