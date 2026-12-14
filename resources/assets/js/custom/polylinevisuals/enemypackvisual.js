// @ts-nocheck
/**
 * What an {@see EnemyPackVisual} asks of the pack it draws, on top of {@see PolylineVisualOwner}.
 *
 * @typedef {Object} EnemyPackVisualOwner
 * @property {function(String, Object)} signal Receives `enemypack:clicked` with the click event when the hull is
 * clicked
 */

/**
 * Draws an enemy pack: the offset hull around its visible enemies, which tells the pack when it is clicked.
 */
class EnemyPackVisual extends HullPolylineVisual {
    /**
     * @inheritDoc
     */
    createHullLayer(points, margin, arcSegments, polygonOptions) {
        let result = super.createHullLayer(points, margin, arcSegments, polygonOptions);
        if (result !== null) {
            result.on('click', (clickEvent) => {
                this.owner.signal(EnemyPack.SIGNALS.ENEMYPACK_CLICKED, {clickEvent: clickEvent});
            });
        }

        return result;
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        EnemyPackVisual,
    });
}
