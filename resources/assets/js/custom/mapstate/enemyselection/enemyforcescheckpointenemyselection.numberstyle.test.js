import {NUMBER_STYLE_ENEMY_FORCES, NUMBER_STYLE_PERCENTAGE} from '../../constants.ts';
import {EnemyForcesCheckpointEnemySelection} from './enemyforcescheckpointenemyselection.js';

// The snackbar shown while an admin assigns enemies to a checkpoint says how much that checkpoint
// currently holds. Like the checkpoint's own pill and tooltip, that figure is a group total, so it
// follows the "Pull number style" setting - not "Enemy number style", which governs the numbers drawn
// on individual enemies.

/**
 * Runs `_refreshSnackbar()` against a hand-rolled `this`, so no constructor (and none of its snackbar
 * / Leaflet wiring) has to run, and returns the text written into each snackbar element by selector.
 *
 * The two number style settings are deliberately given OPPOSING values, so a test can tell which of
 * the two was consulted.
 *
 * @param {{killZonesNumberStyle: String, mapNumberStyle: String}} options
 * @returns {Object<String, String>}
 */
function refreshSnackbar({killZonesNumberStyle, mapNumberStyle}) {
    const writtenText = {};

    const checkpoint = {
        name: 'Corridor',
        getEnemies: () => [{id: 1}, {id: 2}],
        getEnemyForces: () => 20,
    };

    global.getState = () => ({
        getKillZonesNumberStyle: () => killZonesNumberStyle,
        getMapNumberStyle: () => mapNumberStyle,
    });

    // Echo the key back with its parameters, so a test can assert both which branch ran and the value.
    global.lang = {get: (key, params = {}) => `${key}:${JSON.stringify(params)}`};
    global.$ = (selector) => ({text: (text) => (writtenText[selector] = text)});

    EnemyForcesCheckpointEnemySelection.prototype._refreshSnackbar.call({
        getMapObject: () => checkpoint,
        map: {enemyForcesManager: {getEnemyForcesRequired: () => 80}},
    });

    return writtenText;
}

describe('EnemyForcesCheckpointEnemySelection._refreshSnackbar number style', () => {
    it('refreshSnackbar_givenPullNumberStyleIsEnemyForces_rendersRawEnemyForces', () => {
        // Arrange / Act
        const writtenText = refreshSnackbar({
            killZonesNumberStyle: NUMBER_STYLE_ENEMY_FORCES,
            mapNumberStyle: NUMBER_STYLE_PERCENTAGE,
        });

        // Assert
        expect(writtenText['#map_enemy_forces_checkpoint_edit_snackbar_summary']).toBe(
            'js.enemy_forces_checkpoint_snackbar_summary:' + JSON.stringify({
                enemies: '2',
                amount:  'js.enemy_forces_checkpoint_snackbar_enemy_forces:' + JSON.stringify({enemyForces: '20'}),
            })
        );
    });

    it('refreshSnackbar_givenPullNumberStyleIsPercentage_rendersAPercentage', () => {
        // Arrange / Act
        const writtenText = refreshSnackbar({
            killZonesNumberStyle: NUMBER_STYLE_PERCENTAGE,
            mapNumberStyle: NUMBER_STYLE_ENEMY_FORCES,
        });

        // Assert
        // The opposing "Enemy number style" value must not be able to reach the snackbar.
        expect(writtenText['#map_enemy_forces_checkpoint_edit_snackbar_summary']).toBe(
            'js.enemy_forces_checkpoint_snackbar_summary:' + JSON.stringify({
                enemies: '2',
                amount:  'js.enemy_forces_checkpoint_snackbar_percentage:' + JSON.stringify({percentage: '25'}),
            })
        );
    });
});
