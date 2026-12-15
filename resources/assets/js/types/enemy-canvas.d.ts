/**
 * The canvas enemy classes of enemyvisuals/canvas/, as EnemyMapObjectGroup uses them. Leaflet's
 * Class.extend() types the classes it creates as taking no constructor arguments.
 */
import type {EnemyCanvasSpriteCache} from '../custom/enemyvisuals/canvas/enemycanvasspritecache.js';

export interface EnemyPathInstance extends L.CircleMarker {
}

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

export type EnemyPathConstructor = new (latLng: L.LatLng, options: {
    renderer: L.Canvas;
    spriteCache: EnemyCanvasSpriteCache;
}) => EnemyPathInstance;

export type EnemyCanvasRendererConstructor = new (options: L.RendererOptions) => L.Canvas;

export interface EnemyCanvasSpriteCacheOptions {
    pixelRatio?: number;
    onImageLoaded?: (url: string) => void;
    createCanvas?: (width: number, height: number) => HTMLCanvasElement;
    createImage?: () => HTMLImageElement;
}

export type EnemyCanvasSpriteCacheConstructor = new (options?: EnemyCanvasSpriteCacheOptions) => EnemyCanvasSpriteCache;
