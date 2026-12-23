import {c} from '../constants.ts';
import {MapObjectGroup} from './mapobjectgroup.ts';

const {signalsOf} = require('../../test/signals');
// MapObjectGroup._showReceivedFromEcho() labels the changed map object with the name of the user who
// changed it. Leaflet renders string tooltip content as HTML, and that name is another user's text.

globalThis.KillZone = class KillZone {
    static SIGNALS = signalsOf('KillZone');
};
globalThis.Handlebars = require('handlebars');

describe('MapObjectGroup._showReceivedFromEcho', () => {
    let originalGetState;

    beforeEach(() => {
        vi.useFakeTimers();
        originalGetState = globalThis.getState;

        globalThis.getState = () => ({
            isEchoEnabled: () => true,
            getUser: () => ({public_key: 'local-user'}),
        });
    });

    afterEach(() => {
        vi.useRealTimers();
        globalThis.getState = originalGetState;
    });

    /**
     * A Leaflet layer as far as its tooltip goes: one at a time, open until it is closed.
     *
     * @returns {Object}
     */
    function buildLayer() {
        return {
            _tooltip: undefined,
            _isOpen: false,
            getTooltip() {
                return this._tooltip;
            },
            bindTooltip: vi.fn(function (content, options) {
                this._tooltip = {content, options};
                this._isOpen = true;
                return this;
            }),
            closeTooltip() {
                this._isOpen = false;
            },
            unbindTooltip() {
                this._tooltip = null;
                this._isOpen = false;
            },
            /** What the user reads on the layer */
            shown() {
                return this._isOpen ? this._tooltip.content : null;
            },
        };
    }

    /**
     * @param {string|null} label The object's own tooltip, null for an object without one
     * @returns {{layer: Object, bindTooltip: Function}}
     */
    function buildLocalMapObject(label = null) {
        const localMapObject = {
            layer: buildLayer(),
            bindTooltip() {
                if (label !== null) {
                    this.layer.bindTooltip(label, {direction: 'top'});
                }
            },
        };
        localMapObject.bindTooltip();

        return localMapObject;
    }

    /**
     * A pull without a kill area, so its outline is its only layer.
     *
     * @param {number} index
     * @returns {KillZone}
     */
    function buildPull(index) {
        const pull = Object.assign(new KillZone(), {
            index,
            layer: null,
            visual: {
                enemiesLayer: null,
                enemyConnectionsLayerGroup: {getLayers: () => [pull.visual.enemiesLayer]},
            },
            bindTooltip() {
                this.visual.enemiesLayer.bindTooltip(`${this.index}`, {className: 'leaflet-tooltip-killzone-index'});
            },
            redraw() {
                this.visual.enemiesLayer = buildLayer();
                this.bindTooltip();
            },
        });
        pull.redraw();

        return pull;
    }

    it('_showReceivedFromEcho_givenUserNameContainingMarkup_bindsTheNameEscaped', () => {
        // Arrange
        const group = Object.create(MapObjectGroup.prototype);
        const localMapObject = buildLocalMapObject();
        const user = {public_key: 'remote-user', color: '#000000', name: '<img src=x onerror=alert(1)>'};

        // Act
        group._showReceivedFromEcho(localMapObject, user);

        // Assert
        const content = localMapObject.layer.bindTooltip.mock.calls[0][0];
        const tooltip = document.createElement('div');
        tooltip.innerHTML = content;
        expect(tooltip.children.length).toBe(0);
        expect(tooltip.textContent).toBe(user.name);
    });

    it('_showReceivedFromEcho_givenPlainUserName_bindsTheNameUnchanged', () => {
        // Arrange
        const group = Object.create(MapObjectGroup.prototype);
        const localMapObject = buildLocalMapObject();

        // Act
        group._showReceivedFromEcho(localMapObject, {public_key: 'remote-user', color: '#000000', name: 'Wotuu'});

        // Assert
        expect(localMapObject.layer.bindTooltip).toHaveBeenCalledWith('Wotuu', {
            permanent: true,
            className: 'echo_user_remote-user_tooltip text-white',
            direction: 'top',
        });
    });

    it('_showReceivedFromEcho_givenTheLocalUsersOwnChange_bindsNoTooltip', () => {
        // Arrange
        const group = Object.create(MapObjectGroup.prototype);
        const localMapObject = buildLocalMapObject();

        // Act
        group._showReceivedFromEcho(localMapObject, {public_key: 'local-user', color: '#000000', name: 'Me'});

        // Assert
        expect(localMapObject.layer.bindTooltip).not.toHaveBeenCalled();
    });

    it('_showReceivedFromEcho_givenEchoDisabled_bindsNoTooltip', () => {
        // Arrange
        globalThis.getState = () => ({
            isEchoEnabled: () => false,
            getUser: () => ({public_key: 'local-user'}),
        });
        const group = Object.create(MapObjectGroup.prototype);
        const localMapObject = buildLocalMapObject();

        // Act
        group._showReceivedFromEcho(localMapObject, {public_key: 'remote-user', color: '#000000', name: 'Wotuu'});

        // Assert
        expect(localMapObject.layer.bindTooltip).not.toHaveBeenCalled();
    });

    it('_showReceivedFromEcho_givenFadeOutTimeoutElapsed_replacesTheNameWithTheObjectsOwnTooltip', () => {
        // Arrange
        const group = Object.create(MapObjectGroup.prototype);
        const localMapObject = buildLocalMapObject('A comment');
        group._showReceivedFromEcho(localMapObject, {public_key: 'remote-user', color: '#000000', name: 'Wotuu'});

        // Act
        vi.advanceTimersByTime(c.map.echo.tooltipFadeOutTimeoutMs - 1);
        const shownBeforeTimeout = localMapObject.layer.shown();
        vi.advanceTimersByTime(1);

        // Assert
        expect(shownBeforeTimeout).toBe('Wotuu');
        expect(localMapObject.layer.shown()).toBe('A comment');
    });

    it('_showReceivedFromEcho_givenLayerReplacedBeforeFadeOut_leavesTheNewLayerAlone', () => {
        // Arrange
        const group = Object.create(MapObjectGroup.prototype);
        const localMapObject = buildLocalMapObject('A comment');
        const oldLayer = localMapObject.layer;
        group._showReceivedFromEcho(localMapObject, {public_key: 'remote-user', color: '#000000', name: 'Wotuu'});
        localMapObject.layer = buildLayer();

        // Act
        vi.advanceTimersByTime(c.map.echo.tooltipFadeOutTimeoutMs);

        // Assert
        expect(oldLayer.shown()).toBeNull();
        expect(localMapObject.layer.bindTooltip).not.toHaveBeenCalled();
    });

    it('_showReceivedFromEcho_givenTwoChangesToAnObjectWithoutTooltip_leavesNoNameBehind', () => {
        // Arrange
        const group = Object.create(MapObjectGroup.prototype);
        const localMapObject = buildLocalMapObject();
        const user = {public_key: 'remote-user', color: '#000000', name: 'Wotuu'};
        group._showReceivedFromEcho(localMapObject, user);
        vi.advanceTimersByTime(c.map.echo.tooltipFadeOutTimeoutMs / 2);
        group._showReceivedFromEcho(localMapObject, user);
        const shownAfterSecondChange = localMapObject.layer.shown();

        // Act
        vi.advanceTimersByTime(c.map.echo.tooltipFadeOutTimeoutMs);

        // Assert
        expect(shownAfterSecondChange).toBe('Wotuu');
        expect(localMapObject.layer.shown()).toBeNull();
    });

    it('_showReceivedFromEcho_givenPull_showsItsCurrentNumberAfterFadeOut', () => {
        // Arrange
        const group = Object.create(MapObjectGroup.prototype);
        const pull = buildPull(3);
        group._showReceivedFromEcho(pull, {public_key: 'remote-user', color: '#000000', name: 'Wotuu'});
        const shownBeforeTimeout = pull.visual.enemiesLayer.shown();
        pull.index = 4;

        // Act
        vi.advanceTimersByTime(c.map.echo.tooltipFadeOutTimeoutMs);

        // Assert
        expect(shownBeforeTimeout).toBe('Wotuu');
        expect(pull.visual.enemiesLayer.shown()).toBe('4');
    });

    it.each([
        ['OnTheSameOutline', false],
        ['ThatRedrawsTheOutline', true],
    ])('_showReceivedFromEcho_givenSecondChangeToAPull%s_showsTheNewerNameForItsFullTime', (_, isRedrawn) => {
        // Arrange
        const group = Object.create(MapObjectGroup.prototype);
        const pull = buildPull(3);
        const half = c.map.echo.tooltipFadeOutTimeoutMs / 2;
        group._showReceivedFromEcho(pull, {public_key: 'remote-user', color: '#000000', name: 'First'});
        vi.advanceTimersByTime(half);
        if (isRedrawn) {
            pull.redraw();
        }
        group._showReceivedFromEcho(pull, {public_key: 'other-user', color: '#000000', name: 'Second'});

        // Act
        vi.advanceTimersByTime(half);
        const shownAfterFirstTimeout = pull.visual.enemiesLayer.shown();
        vi.advanceTimersByTime(half);

        // Assert
        expect(shownAfterFirstTimeout).toBe('Second');
        expect(pull.visual.enemiesLayer.shown()).toBe('3');
    });

    it('_showReceivedFromEcho_givenPullThatGotItsNumberBackEarly_keepsTheNumber', () => {
        // Arrange
        const group = Object.create(MapObjectGroup.prototype);
        const pull = buildPull(3);
        group._showReceivedFromEcho(pull, {public_key: 'remote-user', color: '#000000', name: 'Wotuu'});
        pull.bindTooltip();

        // Act
        vi.advanceTimersByTime(c.map.echo.tooltipFadeOutTimeoutMs);

        // Assert
        expect(pull.visual.enemiesLayer.shown()).toBe('3');
    });

    it('_showReceivedFromEcho_givenPullDeletedBeforeFadeOut_doesNotThrow', () => {
        // Arrange
        const group = Object.create(MapObjectGroup.prototype);
        const pull = buildPull(3);
        const outline = pull.visual.enemiesLayer;
        group._showReceivedFromEcho(pull, {public_key: 'remote-user', color: '#000000', name: 'Wotuu'});
        pull.visual.enemiesLayer = null;

        // Act
        const fadeOut = () => vi.advanceTimersByTime(c.map.echo.tooltipFadeOutTimeoutMs);

        // Assert
        expect(fadeOut).not.toThrow();
        expect(outline.shown()).toBeNull();
    });
});
