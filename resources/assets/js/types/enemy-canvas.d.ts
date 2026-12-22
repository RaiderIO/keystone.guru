/**
 * The canvas enemy classes of enemyvisuals/canvas/, as EnemyMapObjectGroup uses them. Leaflet's
 * Class.extend() types the classes it creates as taking no constructor arguments.
 */
import type {EnemyPath} from '../custom/enemyvisuals/canvas/enemypath.ts';

export type EnemyPathInstance = EnemyPath;

/** An L.Marker that EnemyMapObjectGroup.getCanvasPath() gave an EnemyPath */
export interface EnemyCanvasMarker extends L.Marker {
    _enemyCanvasPath?: EnemyPathInstance;
}

export interface EnemyCanvasLayerGroupInstance extends L.LayerGroup {
    promote(marker: L.Marker): boolean;
    demote(marker: L.Marker): boolean;
}

export type EnemyCanvasLayerGroupConstructor = new (layers: L.Layer[], options: {
    resolvePath: (marker: L.Marker) => EnemyPathInstance;
}) => EnemyCanvasLayerGroupInstance;

export type EnemyCanvasRendererConstructor = new (options: L.RendererOptions) => L.Canvas;
