import {AFFIX_AWAKENED, ENEMY_CANVAS_PANE, MAP_OBJECT_GROUP_ENEMY, NPC_CLASSIFICATION_ID_FINAL_BOSS} from '../constants.ts';
import {MapObjectGroup} from './mapobjectgroup.ts';
import {EnemyPatrolMapObjectGroup} from './enemypatrolmapobjectgroup.ts';
import type {EnemyCanvasLayerGroupConstructor, EnemyCanvasLayerGroupInstance, EnemyCanvasMarker, EnemyCanvasRendererConstructor, EnemyPathInstance} from '../../types/enemy-canvas.d.ts';
import type {EnemyPayload} from '../../types/map-payload.d.ts';
import type {RemoteMapObject} from './mapobjectgroup.ts';

export class EnemyMapObjectGroup extends MapObjectGroup<Enemy> {
    static SIGNALS = Object.freeze({
        ...MapObjectGroup.SIGNALS,
        FOCUSEDENEMY_CHANGED: 'focusedenemy:changed',
    });

    declare _focusedEnemy: Enemy | null;
    // Created on first use
    declare _canvasStyleProbe?: EnemyCanvasStyleProbe;
    declare _canvasRenderer?: L.Canvas;
    declare _canvasSpriteCache?: EnemyCanvasSpriteCache;

    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, MAP_OBJECT_GROUP_ENEMY, editable);

        this.fa_class = 'fa-users';

        // The enemy that is focused by the user (mouse overed)
        this._focusedEnemy = null;

        getState().register(StateManager.SIGNALS.MDTMAPPINGMODEENABLED_CHANGED, this, this._onMdtMappingModeEnabledChanged.bind(this));
    }

    /**
     * Enemies are drawn on one shared canvas when the page asked for it, and never where they can be
     * edited: dragging and the edit toolbar need real markers.
     * @inheritDoc
     */
    isCanvasRendered() {
        let options = this.manager.map.options;

        return options.canvasEnemyRenderer === true && !options.edit && !getState().isMapAdmin();
    }

    /**
     * @inheritDoc
     */
    _createLayerGroup() {
        if (!this.isCanvasRendered()) {
            return super._createLayerGroup();
        }

        return new (EnemyCanvasLayerGroup as EnemyCanvasLayerGroupConstructor)([], {
            resolvePath: this.getCanvasPath.bind(this),
        });
    }

    /**
     * The canvas path that draws the enemy owning this marker, created on first use.
     */
    getCanvasPath(marker: EnemyCanvasMarker): EnemyPathInstance {
        if (!(marker._enemyCanvasPath instanceof EnemyPath)) {
            marker._enemyCanvasPath = new EnemyPath(marker.getLatLng(), {
                renderer: this._getCanvasRenderer(),
                spriteCache: this._getCanvasSpriteCache(),
            });
        }

        return marker._enemyCanvasPath;
    }

    /**
     * Shows a canvas-drawn enemy as its DOM marker instead, for UI that has to attach to its DOM.
     * @returns False when enemies are not canvas-rendered, or the marker was not promoted.
     */
    promoteToDomMarker(marker: L.Marker): boolean {
        return this.layerGroup instanceof EnemyCanvasLayerGroup && (this.layerGroup as EnemyCanvasLayerGroupInstance).promote(marker);
    }

    /**
     * @returns False when the marker was not promoted.
     */
    demoteToCanvas(marker: L.Marker): boolean {
        return this.layerGroup instanceof EnemyCanvasLayerGroup && (this.layerGroup as EnemyCanvasLayerGroupInstance).demote(marker);
    }

    getCanvasStyleProbe(): EnemyCanvasStyleProbe {
        if (!(this._canvasStyleProbe instanceof EnemyCanvasStyleProbe)) {
            // Inside the map container, so text inherits the colour and font the DOM icons do
            this._canvasStyleProbe = new EnemyCanvasStyleProbe(this.manager.map.leafletMap.getContainer());
        }

        return this._canvasStyleProbe;
    }

    /**
     * @private
     */
    _getCanvasRenderer(): L.Canvas {
        if (!(this._canvasRenderer instanceof L.Canvas)) {
            let leafletMap = this.manager.map.leafletMap;
            if (!leafletMap.getPane(ENEMY_CANVAS_PANE)) {
                // Above the overlay pane's pulls and patrols, below the marker pane's DOM markers. Leaflet's
                // canvas renderer never passes a click on to the layers underneath, so the map-sized canvas
                // only takes pointer events while the mouse is over an enemy - see EnemyCanvasRenderer.
                let pane = leafletMap.createPane(ENEMY_CANVAS_PANE);
                pane.style.zIndex = '590';
                pane.style.pointerEvents = 'none';
            }

            this._canvasRenderer = new (EnemyCanvasRenderer as EnemyCanvasRendererConstructor)({pane: ENEMY_CANVAS_PANE});
        }

        return this._canvasRenderer;
    }

    /**
     * @private
     */
    _getCanvasSpriteCache(): EnemyCanvasSpriteCache {
        if (!(this._canvasSpriteCache instanceof EnemyCanvasSpriteCache)) {
            let self = this;
            this._canvasSpriteCache = new EnemyCanvasSpriteCache({
                onImageLoaded: function () {
                    self._redrawCanvasPaths();
                },
            });

            // Sprite text in a web font that is not loaded yet (the obsolete/overpulled icon glyphs) is
            // rendered in a fallback font; the load that starts ends here
            if (typeof document.fonts !== 'undefined') {
                document.fonts.addEventListener('loadingdone', function () {
                    self._canvasSpriteCache!.clear();
                    self._redrawCanvasPaths();
                });
            }
        }

        return this._canvasSpriteCache;
    }

    /**
     * @private
     */
    _redrawCanvasPaths() {
        for (let key in this.objects) {
            let layer = this.objects[key].layer as EnemyCanvasMarker | null;
            if (layer !== null && layer._enemyCanvasPath instanceof EnemyPath) {
                layer._enemyCanvasPath.redraw();
            }
        }
    }

    /**
     * Called when the MDT mapping mode enabled has changed
     * @private
     */
    _onMdtMappingModeEnabledChanged() {
        // Refresh visibility of all enemies
        this._updateVisibility();
    }

    /**
     * Gets the currently focused enemy.
     */
    getFocusedEnemy(): Enemy | null {
        console.assert(this instanceof EnemyMapObjectGroup, 'this is not a EnemyMapObjectGroup', this);
        return this._focusedEnemy;
    }

    /**
     * Sets the enemy that is focused by the user (mouse overed).
     */
    setFocusedEnemy(enemy: Enemy | null) {
        console.assert(this instanceof EnemyMapObjectGroup, 'this is not a EnemyMapObjectGroup', this);

        this._focusedEnemy = enemy;
        this.signal(EnemyMapObjectGroup.SIGNALS.FOCUSEDENEMY_CHANGED, {focusedenemy: this._focusedEnemy});
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects(): RemoteMapObject[] {
        let mapContext = getState().getMapContext();
        let enemies = mapContext.getEnemies();
        if (mapContext instanceof MapContextMappingVersionEdit) {
            // Union to create new array
            enemies = _.union(enemies, mapContext.getMdtEnemies());
        }
        return enemies;
    }

    /**
     * @inheritDoc
     */
    _createLayer(remoteMapObject: Pick<EnemyPayload, 'lat' | 'lng'>): L.Marker {
        let layer = new LeafletEnemyMarker();
        layer.setLatLng(L.latLng(remoteMapObject.lat, remoteMapObject.lng));
        return layer;
    }

    /**
     * @inheritDoc
     */
    _createMapObject(layer: L.Marker | null, options: Record<string, any> = {}): Enemy {
        console.assert(this instanceof EnemyMapObjectGroup, 'this is not a EnemyMapObjectGroup', this);

        let mapContext = getState().getMapContext();
        if (getState().isMapAdmin()) {
            return new AdminEnemy(this.manager.map, layer);
        } else if (mapContext instanceof MapContextLiveSession) {
            return new LiveSessionEnemy(this.manager.map, layer);
        } else if (mapContext instanceof MapContextDungeonRouteSearch) {
            return new SearchEnemy(this.manager.map, layer);
        } else {
            return new Enemy(this.manager.map, layer);
        }
    }

    /**
     * @protected
     */
    _updateMapObject(remoteMapObject: RemoteMapObject, mapObject: Enemy, options: Record<string, any> = {}): Enemy {
        super._updateMapObject(remoteMapObject, mapObject, options);

        // Refresh visual if not created new, AFTER setting the NPC again etc.
        mapObject.visual!.refresh();

        return mapObject;
    }

    load() {
        super.load();

        let mapContext = getState().getMapContext();
        let isRouteAwakened = mapContext.hasAffix(AFFIX_AWAKENED);

        let enemyPatrolMapObjectGroup = this.manager.getEnemyPatrolMapObjectGroup();

        // Couple awakened enemies to each other
        for (let key in this.objects) {
            let enemy: Enemy = this.objects[key];

            // Check only those Awakened mobs that are not part of the final boss pack
            if (isRouteAwakened && enemy.npc !== null && enemy.isAwakenedNpc() && enemy.enemy_pack_id === -1) {
                for (let nestedKey in this.objects) {
                    let enemyCandidate = this.objects[nestedKey];

                    // Don't check ourselves, only match those enemies with the same npc id and seasonal_index that are part of the final boss pack
                    if (enemyCandidate.id !== enemy.id && enemyCandidate.npc !== null &&
                        enemyCandidate.isAwakenedNpc() && enemyCandidate.npc.id === enemy.npc.id &&
                        enemyCandidate.seasonal_index === enemy.seasonal_index &&
                        enemyCandidate.enemy_pack_id !== null) {

                        enemy.setLinkedAwakenedEnemy(enemyCandidate);
                        break;
                    }
                }
            }

            // Assign exclusive enemies
            if (enemy.exclusive_enemy_id !== null) {

                for (let nestedKey in this.objects) {
                    let enemyCandidate = this.objects[nestedKey];

                    // Don't check ourselves, only match those enemies with the same npc id and seasonal_index that are part of the final boss pack
                    if (enemyCandidate.id === enemy.exclusive_enemy_id) {
                        enemy.setExclusiveEnemy(enemyCandidate);
                        break;
                    }
                }
            }

            if (mapContext instanceof MapContextDungeonRoute) {
                let enemyRaidMarkers = mapContext.getEnemyRaidMarkers();
                // Assign raid markers to this enemy if it was assigned one
                for (let i = 0; i < enemyRaidMarkers.length; i++) {
                    let enemyRaidMarker = enemyRaidMarkers[i];
                    if (enemyRaidMarker.enemy_id === enemy.id) {
                        enemy.setRaidMarkerKey(enemyRaidMarker.raid_marker_key);
                        break;
                    }
                }
            }

            // enemyPatrolMapObjectGroup may be false if we're generating thumbnails
            // Assign patrols to enemies if they have it
            if (enemyPatrolMapObjectGroup instanceof EnemyPatrolMapObjectGroup && enemy.enemy_patrol_id !== null) {
                let enemyPatrol = enemyPatrolMapObjectGroup.findMapObjectById(enemy.enemy_patrol_id);
                if (enemyPatrol !== null) {
                    enemy.setEnemyPatrol(enemyPatrol);
                } else {
                    console.error(`Unable to find enemy patrol ${enemy.enemy_patrol_id} that is coupled to enemy ${enemy.id}`);
                }
            }
        }

        if (getState().isMapAdmin()) {
            // After adding all the enemies, redraw the connections to all enemies in the patrols
            for (let key in enemyPatrolMapObjectGroup!.objects) {
                (enemyPatrolMapObjectGroup!.objects[key] as AdminEnemyPatrol).redrawConnectionsToEnemies();
            }
        }
    }

    getEnemyByNpcIdAndMdtId(npcId: number, mdtId: number): Enemy | null {
        for (let key in this.objects) {
            let enemy = this.objects[key];
            if (enemy.npc_id === npcId && enemy.mdt_id === mdtId) {
                return enemy;
            }
        }
        return null;
    }

    /**
     * Helper function to fetch the final boss of this dungeon.
     */
    getFinalBoss(): Enemy | null {
        let finalBoss = null;
        for (let key in this.objects) {
            let enemy = this.objects[key];
            if (enemy.npc !== null && enemy.npc.classification_id === NPC_CLASSIFICATION_ID_FINAL_BOSS) {
                finalBoss = enemy;
                break;
            }
        }

        return finalBoss;
    }
}
