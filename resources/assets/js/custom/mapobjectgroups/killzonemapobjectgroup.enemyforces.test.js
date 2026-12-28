import {EnemyForcesManager} from '../enemyforces/enemyforcesmanager.ts';
import {KillZone} from '../models/killzone.ts';
import {Signalable} from '../signalable.ts';
import {KillZoneMapObjectGroup} from './killzonemapobjectgroup.ts';

// ---------------------------------------------------------------------------
// The real mass save, the real way a pull passes its answer on, and the real total. The enemies of a pull are worth 10.
// ---------------------------------------------------------------------------

/**
 * @param {number} id
 * @param {number} index
 * @returns {KillZone}
 */
function buildKillZone(id, index) {
    return Object.assign(Object.create(KillZone.prototype), new Signalable(), {
        id,
        index,
        color: '#123456',
        enemies: [id],
        _deleted: false,
        _isDeleteInFlight: false,
        _fieldsChangedDuringCreate: [],
        getSaveData(fields) {
            return Object.fromEntries(['id', 'index', 'color', 'enemies'].filter(name => name === 'id' || fields === '*' || fields.includes(name)).map(name => [name, this[name]]));
        },
        trackSave: () => () => false,
        setSynced: () => {},
        redrawConnectionsToEnemies: () => {},
        // The server does not send a total with one pull
        save() {
            globalThis.$.ajax({type: 'POST', success: (json) => this.onSaveSuccess(json)});
        },
    });
}

describe('KillZoneMapObjectGroup enemy forces', () => {
    const previous = {};
    let group;
    let requests;
    let enemyForcesManager;

    beforeEach(() => {
        ['$', 'getState'].forEach(name => previous[name] = globalThis[name]);
        requests = {};
        globalThis.$ = {...previous.$, ajax: (request) => requests[request.type] = request};
        globalThis.getState = () => ({
            getMapContext: () => ({getPublicKey: () => 'abc', getPullGradientApplyAlways: () => true}),
            getPullGradientHandlers: () => [[0, '#ff0000'], [100, '#0000ff']],
        });

        // Without the constructor, which wants a real map
        group = Object.assign(Object.create(KillZoneMapObjectGroup.prototype), new Signalable(), {names: ['killzone'], objects: {}, _initialized: false});
        enemyForcesManager = new EnemyForcesManager({mapObjectGroupManager: {getKillZoneMapObjectGroup: () => group}});
        group.loadMapObject = ({index}) => addPull(-1, index);
        addPull(1, 1);
        addPull(2, 2);
    });

    afterEach(() => {
        Object.assign(globalThis, previous);
    });

    /**
     * @param {number} id
     * @param {number} index
     * @returns {KillZone}
     */
    function addPull(id, index) {
        const killZone = group.objects[`killzone-${id}`] = buildKillZone(id, index);
        group.signal(KillZoneMapObjectGroup.SIGNALS.OBJECT_ADD, {object: killZone});
        group.signal(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMYADDED, {killzone: killZone, enemy: {getEnemyForces: () => 10}});

        return killZone;
    }

    it.each([
        {name: 'last, the mass answer first', after: null, order: ['PUT', 'POST']},
        {name: 'last, the mass answer last', after: null, order: ['POST', 'PUT']},
        {name: 'between others, the mass answer first', after: 1, order: ['PUT', 'POST']},
        {name: 'between others, the mass answer last', after: 1, order: ['POST', 'PUT']},
    ])('createNewPull_givenTheMassAnswerDoesNotCountTheNewPull_keepsTheTotal ($name)', ({after, order}) => {
        // Arrange
        const answers = {PUT: {enemy_forces: 20}, POST: {id: 3}};

        // Act
        group.createNewPull([3], group.objects[`killzone-${after}`]);
        const totals = [enemyForcesManager.getEnemyForces()];
        for (const type of order) {
            requests[type].success(answers[type]);
            totals.push(enemyForcesManager.getEnemyForces());
        }

        // Assert
        expect(totals).toEqual([30, 30, 30]);
    });

    it('massSave_givenItSendsTheEnemies_takesTheTotalOfTheAnswer', () => {
        // Act
        group.massSave('*');
        requests.PUT.success({enemy_forces: 25});

        // Assert
        expect(enemyForcesManager.getEnemyForces()).toBe(25);
    });
});
