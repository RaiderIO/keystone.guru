import {HullPolylineVisual} from './hullpolylinevisual.js';

/**
 * What an {@see EnemyPackVisual} asks of the pack it draws, on top of {@see PolylineVisualOwner}.
 *
 * @typedef {import('./polylinevisual.js').PolylineVisualOwner & {
 *     signal: (name: String, data: Object) => void,
 * }} EnemyPackVisualOwner signal receives `enemypack:clicked` with the click event when the hull is clicked
 */

/**
 * Draws an enemy pack: the offset hull around its visible enemies, which tells the pack when it is clicked.
 */
export class EnemyPackVisual extends HullPolylineVisual {
    /**
     * @inheritDoc
     */
    createHullLayer(points, margin, arcSegments, polygonOptions) {
        let result = super.createHullLayer(points, margin, arcSegments, polygonOptions);
        if (result !== null) {
            result.on('click', (clickEvent) => {
                /** @type {EnemyPackVisualOwner} */ (this.owner).signal(EnemyPack.SIGNALS.ENEMYPACK_CLICKED, {clickEvent: clickEvent});
            });
        }

        return result;
    }
}
