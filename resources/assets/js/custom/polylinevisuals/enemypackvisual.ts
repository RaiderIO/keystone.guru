import {HullPolylineVisual} from './hullpolylinevisual.ts';
import type {PolylineVisualOwner} from './polylinevisual.ts';

/**
 * What an {@see EnemyPackVisual} asks of the pack it draws, on top of {@see PolylineVisualOwner}.
 * signal receives `enemypack:clicked` with the click event when the hull is clicked
 */
export type EnemyPackVisualOwner = PolylineVisualOwner & {
    signal: (name: string, data: object) => void,
};

/**
 * Draws an enemy pack: the offset hull around its visible enemies, which tells the pack when it is clicked.
 */
export class EnemyPackVisual extends HullPolylineVisual {
    /**
     * @inheritDoc
     */
    createHullLayer(points: [number, number][], margin: number, arcSegments: (hullPointCount: number) => number, polygonOptions: L.PolylineOptions): L.Polygon | null {
        let result = super.createHullLayer(points, margin, arcSegments, polygonOptions);
        if (result !== null) {
            result.on('click', (clickEvent) => {
                (this.owner as EnemyPackVisualOwner).signal(EnemyPack.SIGNALS.ENEMYPACK_CLICKED, {clickEvent: clickEvent});
            });
        }

        return result;
    }
}
