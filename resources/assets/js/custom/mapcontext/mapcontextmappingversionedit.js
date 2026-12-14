class MapContextMappingVersionEdit extends MapContextMappingVersion {
    constructor(options) {
        super(options);
    }

    /**
     *
     * @returns {[]}
     */
    getMdtEnemies() {
        return this._options.dungeon.enemiesMdt;
    }

    /**
     * Looks through every floor of the dungeon, not only the ones the editor can show: a floor union or floor switch
     * marker on the facade points at floors that are hidden while editing on the facade, and vice versa.
     *
     * @inheritDoc
     */
    getFloorById(floorId) {
        return this._getAllFloors().find(floor => floor.id === floorId) ?? false;
    }

    /**
     * @inheritDoc
     */
    getFloorSelectValues(excludeFloorId = null) {
        return this._getAllFloors()
            .filter(floor => floor.id !== excludeFloorId)
            .map(floor => ({id: floor.id, name: lang.get(floor.name)}));
    }

    /**
     * @returns {Object[]}
     * @private
     */
    _getAllFloors() {
        return this._options.floors ?? this._options.visibleFloors ?? [];
    }

    /**
     * Every dungeon, by translated name.
     *
     * @param {Boolean} includeCurrentDungeon
     * @returns {{id: Number, name: String}[]}
     */
    getDungeonSelectValues(includeCurrentDungeon = true) {
        return (this._options.dungeonSelectValues ?? [])
            .filter((dungeon) => includeCurrentDungeon || dungeon.id !== this._options.dungeon.id)
            .map((dungeon) => ({id: dungeon.id, name: lang.get(dungeon.name)}))
            .sort((a, b) => a.name.localeCompare(b.name));
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        MapContextMappingVersionEdit,
    });
}
