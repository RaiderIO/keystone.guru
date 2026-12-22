import {EnemyForcesControls} from './enemyforcescontrols.ts';

const jQuery = require('jquery');

describe('EnemyForcesControls.refreshUI', () => {
    let previousJquery;
    let previousGetState;
    let previousLang;

    beforeEach(() => {
        previousJquery = globalThis.$;
        previousGetState = globalThis.getState;
        previousLang = globalThis.lang;
        globalThis.$ = jQuery;
        globalThis.lang = {get: (key) => key};
        jQuery.fn.toggleTooltips = jQuery.fn.refreshTooltips = function () {
            return this;
        };
        document.body.innerHTML = '<div id="map_enemy_forces"><span id="map_enemy_forces_status"></span></div>';
    });

    afterEach(() => {
        globalThis.$ = previousJquery;
        globalThis.getState = previousGetState;
        globalThis.lang = previousLang;
        delete jQuery.fn.toggleTooltips;
        delete jQuery.fn.refreshTooltips;
    });

    test.each([
        [100, 'map_enemy_forces_ok'],
        [120, 'map_enemy_forces_too_much_warning'],
    ])('refreshUI_givenTooLittleForcesThatBecome%iPercent_replacesTheWarning', (forces, expectedClass) => {
        // Arrange
        let enemyForces = 50;
        const map = {
            options: {embed: false},
            enemyForcesManager: {
                getEnemyForces: () => enemyForces,
                getEnemyForcesRequired: () => 100,
                getEnemyForcesOverride: () => null,
            },
            mapObjectGroupManager: {getKillZoneMapObjectGroup: () => ({hasKilledAllRequiredEnemies: () => true})},
        };
        globalThis.getState = () => ({getDungeonMap: () => map});
        const controls = Object.assign(Object.create(EnemyForcesControls.prototype), {map: map});
        controls.refreshUI();
        const classBefore = document.getElementById('map_enemy_forces').className;
        enemyForces = forces;

        // Act
        controls.refreshUI();

        // Assert
        expect(classBefore).toBe('map_enemy_forces_too_little_warning');
        expect(document.getElementById('map_enemy_forces').className).toBe(expectedClass);
    });
});
