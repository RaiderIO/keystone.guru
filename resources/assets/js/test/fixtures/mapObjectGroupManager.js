// ---------------------------------------------------------------------------
// A stand-in MapObjectGroupManager for tests whose code under test reads map object groups off
// `map.mapObjectGroupManager`.
//
// The fake is built on the real MapObjectGroupManager prototype, so the named accessors
// (getEnemyMapObjectGroup(), getKillZoneMapObjectGroup(), ...) are the production ones; only
// getByName() - the single lookup they all go through - is replaced by the test's resolver. That keeps
// each test in charge of which groups exist without having to stub every accessor by hand.
// ---------------------------------------------------------------------------

/**
 * @param {function(string): (Object|null|undefined)} resolveGroup Returns the group registered under a
 *        name; null or undefined means "this map has no such group".
 * @returns {MapObjectGroupManager}
 */
function fakeMapObjectGroupManager(resolveGroup) {
    // The Vitest setup file puts the real class on globalThis, the way the browser bundle puts it on window
    const manager = Object.create(globalThis.MapObjectGroupManager.prototype);
    manager.getByName = (name) => resolveGroup(name) ?? null;

    return manager;
}

module.exports = {fakeMapObjectGroupManager};
