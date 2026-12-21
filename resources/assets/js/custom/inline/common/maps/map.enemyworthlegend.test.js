// The legend of the worth score colours: only on screen while enemies are coloured by their worth score.
import {Signalable} from '../../../signalable.ts';
import {StateManager} from '../../../statemanager.ts';
import {CommonMapsMap} from './map.js';

globalThis.$ = globalThis.jQuery = require('jquery');

describe('CommonMapsMap enemy worth legend', () => {
    let enemyDisplayType;
    let state;

    /**
     * @param {String} initialEnemyDisplayType
     */
    function setUp(initialEnemyDisplayType) {
        enemyDisplayType = initialEnemyDisplayType;
        state = new Signalable();
        Object.setPrototypeOf(state, StateManager.prototype);
        state.getEnemyDisplayType = () => enemyDisplayType;
        globalThis.getState = () => state;
        document.body.innerHTML = '<ul id="enemy_worth_legend" hidden></ul>';

        new CommonMapsMap('map', 'common/maps/map', {})._setupEnemyDisplayTypes();
    }

    /**
     * @returns {boolean}
     */
    function isLegendHidden() {
        return document.getElementById('enemy_worth_legend').hidden;
    }

    afterEach(() => {
        delete globalThis.getState;
        document.body.innerHTML = '';
    });

    it('_setupEnemyDisplayTypes_givenEnemyWorthAlreadyActive_showsTheLegend', () => {
        // Act
        setUp('enemy_worth');

        // Assert
        expect(isLegendHidden()).toBe(false);
    });

    it('_setupEnemyDisplayTypes_givenTheDisplayTypeChanges_showsTheLegendOnlyForEnemyWorth', () => {
        // Arrange
        setUp('enemy_portrait');
        const hiddenStates = [isLegendHidden()];

        // Act
        for (const nextEnemyDisplayType of ['enemy_worth', 'enemy_forces']) {
            enemyDisplayType = nextEnemyDisplayType;
            state.signal(StateManager.SIGNALS.ENEMYDISPLAYTYPE_CHANGED, {enemyDisplayType: nextEnemyDisplayType});
            hiddenStates.push(isLegendHidden());
        }

        // Assert
        expect(hiddenStates).toEqual([true, false, true]);
    });
});
