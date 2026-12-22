import {c} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.js';
import {MapObjectGroup} from '../mapobjectgroups/mapobjectgroup.ts';
import {MapObject} from '../models/mapobject.ts';
import {Signalable} from '../signalable.ts';
import type {DrawEvents} from 'leaflet';
import type {Floor} from '../../types/mapping.d.ts';

export class EnemyAttaching {
    declare currentEnemyPackVertices: unknown[];
    declare map: DungeonMap;
    declare currentMouseoverLayer: L.Polygon | null;
    declare currentMouseoverLayerStyle: L.PolylineOptions | null;
    declare lastMouseMoveTime: number;
    declare _mouseMoveListener: L.LeafletMouseEventHandlerFn;
    declare _drawStartListener: L.LeafletEventHandlerFn;
    declare _drawStopListener: L.LeafletEventHandlerFn;

    constructor(map: DungeonMap) {
        console.assert(map instanceof DungeonMap);
        let self = this;

        this.currentEnemyPackVertices = [];

        this.map = map;
        // Anonymous function so we can 'off' properly
        this._mouseMoveListener = function (e: L.LeafletMouseEvent) {
            self._onLeafletMapMouseMove(e);
        }
        this._drawStartListener = function (e) {
            // Drawing an enemy
            if ((e as DrawEvents.DrawStart).layerType === 'enemy') {
                self.map.leafletMap.on('mousemove', self._mouseMoveListener);
            }
        };
        this.map.leafletMap.on(L.Draw.Event.DRAWSTART, this._drawStartListener);

        // Reset
        this._drawStopListener = this._stopTrackingMouse.bind(this);
        this.map.leafletMap.on(L.Draw.Event.DRAWSTOP, this._drawStopListener);
        this.currentMouseoverLayer = null;
        this.currentMouseoverLayerStyle = null;
        this.lastMouseMoveTime = 0;

        // When an enemy is added to the map, set its enemypack to the current mouse over layer (if that exists).
        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
        enemyMapObjectGroup.register(MapObjectGroup.SIGNALS.SAVE_BEFORESEND, this, function (saveBeforeSendEvent) {
            if (self.currentMouseoverLayer !== null) {
                let mapObject = self.map.findMapObjectByLayer(self.currentMouseoverLayer) as MapObject;

                console.assert(mapObject instanceof MapObject, 'mapObject is not a MapObject!', mapObject);
                saveBeforeSendEvent.data.object.enemy_pack_id = mapObject.id;
            }
        });

        // When a pack is created, own all objects that it was placed under
        let enemyPackMapObjectGroup = this.map.mapObjectGroupManager.getEnemyPackMapObjectGroup()!;
        // When an enemy pack is added..
        enemyPackMapObjectGroup.register(MapObjectGroup.SIGNALS.SAVE_SUCCESS, this, function (saveSuccessEvent) {
            // Gather some data
            let newEnemyPack = saveSuccessEvent.data.object;
            let enemyPackPolygon = newEnemyPack.layer;

            // For each enemy we know of
            $.each(enemyMapObjectGroup.objects, function (i, enemy) {
                // Check if it falls in the layer and if something changed; we don't want to make unnecessary requests
                if (!enemy.is_mdt && enemy.layer !== null && enemy.enemy_pack_id !== newEnemyPack.id &&
                    enemy.floor_id === newEnemyPack.floor_id) {
                    let latLng = enemy.layer.getLatLng();
                    if (gju.pointInPolygon({
                            type: 'Point',
                            coordinates: [latLng.lng, latLng.lat]
                        }, enemyPackPolygon.toGeoJSON().geometry) &&
                        enemyMapObjectGroup.isMapObjectVisible(enemy)) {
                        // Bind the enemies
                        enemy.enemy_pack_id = newEnemyPack.id;
                        // Save all enemies so their pack connection is never broken
                        enemy.save();
                    }
                }
            });
        });

        enemyPackMapObjectGroup.register(MapObjectGroup.SIGNALS.OBJECT_CHANGED, this, function (objectChangedEvent) {
            // Gather some data
            let changedEnemyPack = objectChangedEvent.data.object;
            let enemyPackPolygon = changedEnemyPack.layer;

            // For each enemy we know of
            $.each(enemyMapObjectGroup.objects, function (i, enemy) {
                // Check if it falls in the layer and is actually part of the pack
                if (!enemy.is_mdt && enemy.layer !== null && enemy.enemy_pack_id === changedEnemyPack.id &&
                    enemy.floor_id === changedEnemyPack.floor_id) {
                    let latLng = enemy.layer.getLatLng();
                    // If NOT part of the polygon (and visible, we shouldn't add faction hidden enemies to our pack)..
                    if (!gju.pointInPolygon({
                            type: 'Point',
                            coordinates: [latLng.lng, latLng.lat]
                        }, enemyPackPolygon.toGeoJSON().geometry) &&
                        enemyMapObjectGroup.isMapObjectVisible(enemy)) {
                        // Remove it from the pack
                        enemy.enemy_pack_id = null;
                        // Save enemy so their pack connection is broken
                        enemy.save();
                    }
                }
            });
        });

        // When an enemy pack is removed..
        enemyPackMapObjectGroup.register(MapObjectGroup.SIGNALS.OBJECT_DELETED, this, function (objectDeletedEvent) {
            // Gather some data
            let deletedEnemyPack = objectDeletedEvent.data.object;

            // For each enemy we know of, cannot use rawEnemies for reasons I can't be bothered to figure out rn
            $.each(enemyMapObjectGroup.objects, function (i, enemy) {
                if (enemy.enemy_pack_id === deletedEnemyPack.id) {
                    enemy.enemy_pack_id = null;
                    enemy.save();
                }
            });
        });
    }

    /**
     * @private
     */
    _stopTrackingMouse(): void {
        this.map.leafletMap.off('mousemove', this._mouseMoveListener);
        this.resetCurrentMouseoverLayer();
    }

    _onLeafletMapMouseMove(e: L.LeafletMouseEvent): void {
        let self = this;

        // let layers = leafletPip.pointInLayer(e.latlng, self.map.leafletMap);
        let currTime = (new Date()).getTime();

        let currentFloor = getState().getCurrentFloor() as Floor;

        // Only update once every 1/20th of a second
        if (currTime - this.lastMouseMoveTime > 200) {
            let isMouseStillInLayer = false;
            let enemyPackManager = this.map.mapObjectGroupManager.getEnemyPackMapObjectGroup()!;
            for(let index in enemyPackManager.objects ) {
                let enemyPack = enemyPackManager.objects[index];
                let layer = enemyPack.layer;

                // Only track this when we're 'ghosting' an enemy around to place it somewhere
                // Only polygons may be a target for enemies
                if (layer instanceof L.Polygon && enemyPack.floor_id === currentFloor.id) {
                    // If the mouse is currently in the polygon
                    if (gju.pointInPolygon({
                        type: 'Point',
                        coordinates: [e.latlng.lng, e.latlng.lat]
                    }, layer.toGeoJSON().geometry)) {
                        // If we just entered a new mouseover layer and weren't in one already
                        if (self.currentMouseoverLayer === null) {
                            // Save the options (shallow copy of the object)
                            self.currentMouseoverLayerStyle = $.extend({}, layer.options);
                            self.currentMouseoverLayer = layer;
                            layer.setStyle({
                                fillColor: c.map.admin.mapobject.colors.mouseoverAddEnemy,
                                color: c.map.admin.mapobject.colors.mouseoverAddEnemyBorder
                            });
                            // Don't immediately reset it after we're done
                            isMouseStillInLayer = true;
                        }
                        // We're still in one
                        else if (self.currentMouseoverLayer === layer) {
                            isMouseStillInLayer = true;
                        }
                    }
                }
            }

            // If we were in a layer but no longer
            if (!isMouseStillInLayer) {
                self.resetCurrentMouseoverLayer();
            }

            self.lastMouseMoveTime = currTime;
        }
    }

    /**
     * Stops listening to the map and its object groups, which outlive this instance.
     */
    cleanup(): void {
        console.assert(this instanceof EnemyAttaching, 'this is not an instance of EnemyAttaching', this);

        this.map.leafletMap.off(L.Draw.Event.DRAWSTART, this._drawStartListener);
        this.map.leafletMap.off(L.Draw.Event.DRAWSTOP, this._drawStopListener);
        this._stopTrackingMouse();
        Signalable.unregisterAll(this);
    }

    /**
     * Resets the current mouse over layer, if we have it
     */
    resetCurrentMouseoverLayer(): void {
        console.assert(this instanceof EnemyAttaching, 'this is not an instance of EnemyAttaching', this);

        if (this.currentMouseoverLayer !== null) {
            // No longer in this layer, revert changes
            this.currentMouseoverLayer.setStyle({
                fillColor: this.currentMouseoverLayerStyle!.fillColor,
                color: this.currentMouseoverLayerStyle!.color,
            });
            this.currentMouseoverLayer = null;
        }
    }
}
