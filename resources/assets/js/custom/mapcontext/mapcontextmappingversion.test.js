import {rawMapContext} from '../../test/fixtures/rawMapContext.js';
import {MapContextMappingVersion} from './mapcontextmappingversion.ts';

// ---------------------------------------------------------------------------
// Regression coverage for #4376: MapContextMappingVersion.addRawNpc()/removeRawNpcById()
// read/wrote `this._options.npcs`, but every reader (MapContext.findNpcById()/getNpcs())
// reads `this._options.dungeonNpcs` instead. `_options.npcs` was never initialized anywhere,
// so removeRawNpcById()'s `for...in` over `undefined` silently no-op'd, and addRawNpc()'s
// `.push` on `undefined` threw a TypeError - uncaught inside the live NPC-update event handler,
// aborting the rest of that handler (including the enemy redraw loop) whenever the npc-added
// branch was reached.
// ---------------------------------------------------------------------------

// The class' own methods assert `this instanceof MapContextMappingVersionEdit` via
// console.assert - harmless in a test (it only logs), so a plain instance is fine here.
function makeMapContext(options) {
    const mapContext = new MapContextMappingVersion(rawMapContext(options));
    mapContext.receivedSignals = [];
    for (const event of ['npc:added', 'npc:removed']) {
        mapContext.register(event, {}, (signal) => mapContext.receivedSignals.push({event, data: signal.data}));
    }

    return mapContext;
}

describe('MapContextMappingVersion', () => {
    test('addRawNpc_givenNewNpc_pushesToDungeonNpcsNotNpcs', () => {
        // Arrange
        let mapContext = makeMapContext({dungeonNpcs: [], npcEnemyForces: []});

        // Act
        mapContext.addRawNpc({id: 42, name: 'Test Npc'});

        // Assert
        expect(mapContext._options.dungeonNpcs).toHaveLength(1);
        expect(mapContext._options.dungeonNpcs[0].id).toBe(42);
        expect(mapContext._options.npcs).toBeUndefined();
        expect(mapContext.receivedSignals).toEqual([{event: 'npc:added', data: {npc: mapContext._options.dungeonNpcs[0]}}]);
    });

    test('addRawNpc_givenMatchingNpcEnemyForcesEntry_enrichesTheNpcWithEnemyForces', () => {
        // Arrange
        let mapContext = makeMapContext({
            dungeonNpcs:     [],
            npcEnemyForces: [{id: 42, enemy_forces: 7}],
        });

        // Act
        mapContext.addRawNpc({id: 42, name: 'Test Npc'});

        // Assert
        expect(mapContext._options.dungeonNpcs[0].enemy_forces).toBe(7);
    });

    test('addRawNpc_givenNoMatchingNpcEnemyForcesEntry_leavesTheNpcWithoutEnemyForces', () => {
        // Arrange
        let mapContext = makeMapContext({
            dungeonNpcs:    [],
            npcEnemyForces: [{id: 41, enemy_forces: 7}],
        });

        // Act
        mapContext.addRawNpc({id: 42, name: 'Test Npc'});

        // Assert
        expect(mapContext._options.dungeonNpcs).toEqual([{id: 42, name: 'Test Npc'}]);
    });

    test('removeRawNpcById_givenExistingNpc_removesItFromDungeonNpcsAndSignalsNpcRemoved', () => {
        // Arrange
        let mapContext = makeMapContext({
            dungeonNpcs:    [{id: 1, name: 'Keep'}, {id: 42, name: 'Remove'}],
            npcEnemyForces: [],
        });

        // Act
        mapContext.removeRawNpcById(42);

        // Assert
        expect(mapContext._options.dungeonNpcs).toHaveLength(1);
        expect(mapContext._options.dungeonNpcs[0].id).toBe(1);
        expect(mapContext.receivedSignals).toEqual([{event: 'npc:removed', data: {npc: {id: 42, name: 'Remove'}}}]);
    });

    test('removeRawNpcById_givenUnknownNpcId_leavesDungeonNpcsUntouched', () => {
        // Arrange
        let mapContext = makeMapContext({
            dungeonNpcs:    [{id: 1, name: 'Keep'}],
            npcEnemyForces: [],
        });

        // Act
        mapContext.removeRawNpcById(999);

        // Assert
        expect(mapContext._options.dungeonNpcs).toEqual([{id: 1, name: 'Keep'}]);
        expect(mapContext.receivedSignals).toEqual([]);
    });
});
