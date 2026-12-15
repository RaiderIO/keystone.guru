// ---------------------------------------------------------------------------
// The smallest raw map context (the object statemanager.blade.php hands to setMapContext()) that every
// real map context constructor accepts: no npcs, spells, map icon types or floors.
// ---------------------------------------------------------------------------

/**
 * @param {Object} overrides Properties replacing or adding to the empty defaults.
 * @returns {Object}
 */
export function rawMapContext(overrides = {}) {
    return {
        dungeonNpcs: [],
        npcEnemyForces: [],
        dungeonSpells: [],
        visibleFloors: [],
        liveSessionState: null,
        static: {
            classColors: [],
            mapIconTypes: [],
            selectableSpells: [],
            unknownMapIconType: {id: 1},
            awakenedObeliskGatewayMapIconType: {id: 2},
        },
        ...overrides,
    };
}
