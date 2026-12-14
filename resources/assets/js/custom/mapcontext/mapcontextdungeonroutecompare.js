/**
 * A read-only map of one dungeon that carries the map contexts of several routes, to draw them together.
 */
class MapContextDungeonRouteCompare extends MapContextDungeonExplore {

    /**
     * @returns {Object[]} The routes' map contexts, in the order they are drawn in
     */
    getDungeonRoutes() {
        return this._options.dungeonRoutes ?? [];
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        MapContextDungeonRouteCompare,
    });
}
