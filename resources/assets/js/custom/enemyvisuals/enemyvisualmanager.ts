import {RafWorkQueue} from '../rafworkqueue.ts';
import {Signalable, type SignalEvent} from '../signalable.ts';
import {MapObjectGroup} from '../mapobjectgroups/mapobjectgroup.js';
import {EnemyPatrolMapObjectGroup} from '../mapobjectgroups/enemypatrolmapobjectgroup.js';
import {EnemyForcesCheckpointMapObjectGroup} from '../mapobjectgroups/enemyforcescheckpointmapobjectgroup.js';
import {EnemyMarkerCuller} from './enemymarkerculler.ts';

// Time budget (ms) for a single frame of the RafWorkQueue draining _visualRefreshQueue before it
// re-queues itself for the next frame. Chosen to leave headroom in a 16.7ms (60fps) frame for
// everything else the browser needs to do (layout, paint, input handling).
export const ENEMY_VISUAL_REFRESH_FRAME_BUDGET_MS = 8;

interface VisualRefreshTask {
    enemy: Enemy;
    /** True to rebuild the visual, false to only refresh its size */
    build: boolean;
}

export class EnemyVisualManager extends Signalable {

    declare map: DungeonMap;
    declare _isMapBeingDragged: boolean;
    declare _lastMouseMoveDistanceCheckTime: number;
    declare _lastMapMoveDistanceCheckTime: number;
    declare _enemyVisibilityMap: {wasVisible: boolean, lastRefreshedZoomLevel: number}[];
    declare _allEnemies: Enemy[];
    declare _visibleEnemies: Enemy[];
    declare _visualRefreshQueue: RafWorkQueue<VisualRefreshTask>;
    declare _enemyMarkerCuller: EnemyMarkerCuller;
    declare _hoveredEnemy: Enemy | null;
    declare _enemyPatrolIdsWithVisualHandlers: Set<number>;
    declare _mouseStoppedMovingTimeoutId: number;

    constructor(map: DungeonMap) {
        super();
        let self = this;

        this.map = map;
        // Keeping track if the map is being dragged; if so don't handle mouse move events as mouse is locked in place on map
        this._isMapBeingDragged = false;
        // The last time we checked moving the mouse and triggering mouse out/in events
        this._lastMouseMoveDistanceCheckTime = 0
        this._lastMapMoveDistanceCheckTime = 0;
        // Used for storing previous visibility states so we know when to refresh the enemy or not
        this._enemyVisibilityMap = [];
        this._allEnemies = [];
        this._visibleEnemies = [];
        // Visuals queued by _onZoomLevelChanged() to refresh/rebuild, spread over multiple
        // rAF-budgeted frames instead of firing one rAF callback per enemy (551 of them landed
        // in a single 116.7ms frame on the Black Temple facade otherwise). Keyed by enemy so a
        // rapid run of zoom events (fast scroll wheel) updates the enemy's already-queued task in
        // place instead of piling up one task per event.
        this._visualRefreshQueue = new RafWorkQueue({
            run: this._runVisualRefreshTask.bind(this),
            frameBudgetMs: ENEMY_VISUAL_REFRESH_FRAME_BUDGET_MS,
        });
        this._enemyMarkerCuller = new EnemyMarkerCuller(this.map, this._allEnemies, () => self._hoveredEnemy);
        this._hoveredEnemy = null;
        // Ids of enemy patrols we've already attached the mouseover/mouseout handlers below to -
        // `save:success` fires on every subsequent save too, not just the initial add, so this
        // guards against re-attaching (and thus leaking) another pair of handlers each time.
        this._enemyPatrolIdsWithVisualHandlers = new Set();

        // There is no mousemoveend function. Every time the mouse of moved a timeout is set for X MS to trigger the mouse
        // move function one last time to properly wrap everything up. If mouse of moved before the timeout, the timeout
        // is refreshed. This is because the final mouse move may not be executed due to optimizations (not executing every
        // time but only once every 50 ms, for example).
        this._mouseStoppedMovingTimeoutId = -1;

        let enemyMapObjectGroup = self.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
        enemyMapObjectGroup.register([MapObjectGroup.SIGNALS.OBJECT_ADD, MapObjectGroup.SIGNALS.SAVE_SUCCESS], this, function (objectAddEvent) {
            let addedEnemy: Enemy = objectAddEvent.data.object;
            let isMdt = (getState().getMdtMappingModeEnabled() && addedEnemy.is_mdt);
            if ((addedEnemy.id > 0 || isMdt) && !self._enemyVisibilityMap.hasOwnProperty(addedEnemy.id)) {
                self._enemyVisibilityMap[addedEnemy.id] = {
                    wasVisible: objectAddEvent.data.object.isVisibleOnScreen(),
                    lastRefreshedZoomLevel: parseInt(String(getState().getMapZoomLevel()))
                };
                self._allEnemies.push(addedEnemy);
            }
        });
        // Both the initial load and a floor switch put their markers on the map after map:refresh
        // has already been handled, so the cull has to be driven by the markers themselves
        // appearing. One event per enemy, coalesced into a single pass on the next frame.
        enemyMapObjectGroup.register(MapObjectGroup.SIGNALS.MAPOBJECT_SHOWN, this, function () {
            self._enemyMarkerCuller.scheduleUpdate();
        });
        enemyMapObjectGroup.register(MapObjectGroup.SIGNALS.OBJECT_DELETED, this, function (objectDeletedEvent) {
            let removedEnemy = objectDeletedEvent.data.object;
            let index = self._allEnemies.indexOf(removedEnemy);
            if (index > -1) {
                self._allEnemies.splice(index, 1);
            }
            index = self._visibleEnemies.indexOf(removedEnemy);
            if (index > -1) {
                self._visibleEnemies.splice(index, 1);
            }
            if (self._hoveredEnemy === removedEnemy) {
                self._hoveredEnemy = null;
            }
            self._visualRefreshQueue.cancel(removedEnemy);
        });

        // This can in theory be moved completely to enemy patrol but I prefer to keep it in here so all the mouse overing
        // code is handled in this class.
        // This code allows mouse over of enemy patrols to highlight the enemies that the patrol is attached to.
        let enemyPatrolMapObjectGroup = self.map.mapObjectGroupManager.getEnemyPatrolMapObjectGroup();
        // May be null when rendering thumbnails
        if (enemyPatrolMapObjectGroup instanceof EnemyPatrolMapObjectGroup) {
            enemyPatrolMapObjectGroup.register([MapObjectGroup.SIGNALS.OBJECT_ADD, MapObjectGroup.SIGNALS.SAVE_SUCCESS], this, function (objectAddEvent) {
                let addedEnemyPatrol: EnemyPatrol = objectAddEvent.data.object;
                if (addedEnemyPatrol.id > 0 && !self._enemyPatrolIdsWithVisualHandlers.has(addedEnemyPatrol.id)) {
                    self._enemyPatrolIdsWithVisualHandlers.add(addedEnemyPatrol.id);

                    let mouseOverFn = function (e: L.LeafletMouseEvent) {
                        if (!(self.map.getMapState() instanceof EditMapState) && addedEnemyPatrol.enemies.length > 0) {
                            for (let i = 0; i < addedEnemyPatrol.enemies.length; i++) {
                                addedEnemyPatrol.enemies[i].visual!.forceMouseOver();
                            }
                        }
                    }

                    let mouseOutFn = function (e: L.LeafletMouseEvent) {
                        if (!(self.map.getMapState() instanceof EditMapState) && addedEnemyPatrol.enemies.length > 0) {
                            for (let i = 0; i < addedEnemyPatrol.enemies.length; i++) {
                                addedEnemyPatrol.enemies[i].visual!.forceMouseOut();
                            }
                        }
                    };

                    addedEnemyPatrol.layer!.on('mouseover', mouseOverFn);
                    addedEnemyPatrol.layer!.on('mouseout', mouseOutFn);

                    // If decorator gets added, register functions to it as well
                    addedEnemyPatrol.register(MapObject.SIGNALS.OBJECT_DECORATORCHANGED, self, function (e) {
                        if (e.data.decorator !== null) {
                            e.data.decorator.on('mouseover', mouseOverFn);
                            e.data.decorator.on('mouseout', mouseOutFn);
                        }
                    });
                }
            });
        }

        // Same as above, but for hovering an enemy forces checkpoint's pill - highlights its members.
        let enemyForcesCheckpointMapObjectGroup = self.map.mapObjectGroupManager.getEnemyForcesCheckpointMapObjectGroup();
        // May be null when rendering thumbnails
        if (enemyForcesCheckpointMapObjectGroup instanceof EnemyForcesCheckpointMapObjectGroup) {
            enemyForcesCheckpointMapObjectGroup.register([MapObjectGroup.SIGNALS.OBJECT_ADD, MapObjectGroup.SIGNALS.SAVE_SUCCESS], this, function (objectAddEvent) {
                let addedEnemyForcesCheckpoint: EnemyForcesCheckpoint = objectAddEvent.data.object;
                if (addedEnemyForcesCheckpoint.id > 0) {
                    addedEnemyForcesCheckpoint.layer!.on('mouseover', function (e) {
                        if (!(self.map.getMapState() instanceof EditMapState)) {
                            let enemies = addedEnemyForcesCheckpoint.getEnemies();
                            for (let i = 0; i < enemies.length; i++) {
                                if (enemies[i].visual !== null) {
                                    enemies[i].visual!.forceMouseOver();
                                }
                            }
                        }
                    });

                    addedEnemyForcesCheckpoint.layer!.on('mouseout', function (e) {
                        if (!(self.map.getMapState() instanceof EditMapState)) {
                            let enemies = addedEnemyForcesCheckpoint.getEnemies();
                            for (let i = 0; i < enemies.length; i++) {
                                if (enemies[i].visual !== null) {
                                    enemies[i].visual!.forceMouseOut();
                                }
                            }
                        }
                    });
                }
            });
        }

        getState().register(StateManager.SIGNALS.MAPZOOMLEVEL_CHANGED, this, this._onZoomLevelChanged.bind(this));
        getState().register(StateManager.SIGNALS.MAPNUMBERSTYLE_CHANGED, this, this._onNumberStyleChanged.bind(this));
        getState().register([StateManager.SIGNALS.UNKILLEDENEMYOPACITY_CHANGED, StateManager.SIGNALS.UNKILLEDIMPORTANTENEMYOPACITY_CHANGED], this, this._onUnkilledEnemyOpacityChanged.bind(this));
        getState().register(StateManager.SIGNALS.ENEMYAGGRESSIVENESSBORDER_CHANGED, this, this._onEnemyAggressivenessBorderChanged.bind(this));
        getState().register(StateManager.SIGNALS.ENEMYDANGEROUSBORDER_CHANGED, this, this._onEnemyDangerousBorderChanged.bind(this));


        getState().register(StateManager.SIGNALS.ENEMYDISPLAYTYPE_CHANGED, this, this._onEnemyDisplayTypeChanged.bind(this));

        this.map.register(DungeonMap.SIGNALS.MAP_REFRESH, this, function () {
            self.map.leafletMap.on('mousemove', self._onLeafletMapMouseMove.bind(self));

            self.map.leafletMap.on('movestart', self._onLeafletMapMoveStart.bind(self));
            self.map.leafletMap.on('move', self._onLeafletMapMove.bind(self));
            self.map.leafletMap.on('moveend', self._onLeafletMapMoveEnd.bind(self));

            self._onLeafletMapMove();
            // A floor switch re-adds every marker to a fresh layer group after this handler runs,
            // so the cull class every one of them was carrying is gone. The pass is queued rather
            // than run here for that reason - by the next frame the new markers exist.
            self._enemyMarkerCuller.scheduleUpdate();
        });

        this.map.register(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this, function (mapStateChangedEvent) {
            if (mapStateChangedEvent.data.newMapState instanceof EditMapState) {
                let focusedEnemy = enemyMapObjectGroup.getFocusedEnemy();
                if (focusedEnemy !== null) {
                    focusedEnemy.visual!._mouseOut();
                }

                if (self._hoveredEnemy !== null) {
                    self._hoveredEnemy.visual!._mouseOut();
                    self._hoveredEnemy = null;
                }
            }
        });
        this.map.register(DungeonMap.SIGNALS.MAP_BEFOREREFRESH, this, function () {
            self.map.leafletMap.off('mousemove', self._onLeafletMapMouseMove.bind(self));

            self.map.leafletMap.off('movestart', self._onLeafletMapMoveStart.bind(self));
            self.map.leafletMap.off('move', self._onLeafletMapMove.bind(self));
            self.map.leafletMap.off('moveend', self._onLeafletMapMoveEnd.bind(self));
        });
    }

    /**
     * Called when the map's zoom level was changed.
     * @private
     */
    _onZoomLevelChanged(zoomLevelChangedEvent: SignalEvent) {
        console.assert(this instanceof EnemyVisualManager, 'this is not an EnemyVisualManager!', this);

        let isMdtMappingModeEnabled = getState().getMdtMappingModeEnabled();
        let bounds = this.map.leafletMap.getBounds();
        this._visibleEnemies = [];

        // Visible enemies queued first so the frames the user is looking at settle before the
        // (possibly still-queued) off-screen always-rebuild enemies catch up
        let visibleTasks: VisualRefreshTask[] = [];
        let invisibleTasks: VisualRefreshTask[] = [];

        for (let i = 0; i < this._allEnemies.length; i++) {
            let enemy = this._allEnemies[i];

            // Only refresh what we can see
            let isMdt = (isMdtMappingModeEnabled && enemy.is_mdt);
            if (enemy.id > 0 || isMdt) {
                let shouldAlwaysRebuild = enemy.visual!.shouldAlwaysRebuild();
                let isVisible = enemy.isVisibleOnScreen(bounds);
                if (shouldAlwaysRebuild || isVisible) {
                    if (isVisible) {
                        this._visibleEnemies.push(enemy);
                    }
                    // If we're mouse hovering the visual, just rebuild it entirely. There are a few things which need
                    // reworking to support a full refresh of the visual
                    let shouldBuild = (shouldAlwaysRebuild || enemy.visual!.isHighlighted() || isMdt);
                    let task = {enemy: enemy, build: shouldBuild};
                    (isVisible ? visibleTasks : invisibleTasks).push(task);
                    // Keep track that we already refreshed all these so they won't be refreshed AGAIN upon move
                    // But don't do this for mdt enemies - just recalculate then
                    if (enemy.id > 0) {
                        this._enemyVisibilityMap[enemy.id].lastRefreshedZoomLevel = parseInt(zoomLevelChangedEvent.data.mapZoomLevel);
                    }
                }
            }
        }

        this._enqueueVisualRefreshTasks(visibleTasks.concat(invisibleTasks));
        this._enemyMarkerCuller.update(bounds);
    }

    /**
     * Queues visual refresh/rebuild tasks to be processed over one or more time-budgeted
     * requestAnimationFrame callbacks, rather than one rAF callback per task (which all run back
     * to back in the same frame regardless of how many are queued). An enemy already queued (e.g.
     * a second zoom event fired before the first finished draining) has its existing task's
     * `build` flag upgraded in place instead of getting a second entry, so a fast run of zoom
     * events can't make the queue grow faster than the time budget drains it.
     * @private
     */
    _enqueueVisualRefreshTasks(tasks: VisualRefreshTask[]) {
        for (let i = 0; i < tasks.length; i++) {
            let task = tasks[i];
            this._visualRefreshQueue.enqueue(task.enemy, task, function (existingTask, incomingTask) {
                existingTask.build = existingTask.build || incomingTask.build;
                return existingTask;
            });
        }
    }

    /**
     * Runs a single queued visual refresh/rebuild task. Called by the RafWorkQueue.
     * @private
     */
    _runVisualRefreshTask(task: VisualRefreshTask) {
        if (task.build) {
            task.enemy.visual!.buildVisual();
        } else {
            task.enemy.visual!.refreshSize();
        }
    }

    /**
     * Called when the number style was changed.
     * @private
     */
    _onNumberStyleChanged(numberStyleChangedEvent: SignalEvent) {
        console.assert(this instanceof EnemyVisualManager, 'this is not an EnemyVisualManager!', this);

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
        for (let key in enemyMapObjectGroup.objects) {
            let enemy = enemyMapObjectGroup.objects[key];

            // Only refresh what we can see
            if (enemy.id > 0 && enemy.isVisible() && enemy.visual!.mainVisual!.shouldRefreshOnNumberStyleChanged()) {
                window.requestAnimationFrame(enemy.visual!.buildVisual.bind(enemy.visual));
            }
        }
    }

    /**
     * Called when the user has changed one of the enemy opacity changed sliders
     * @private
     */
    _onUnkilledEnemyOpacityChanged(unkilledEnemyOpacityChangedEvent: SignalEvent) {
        console.assert(this instanceof EnemyVisualManager, 'this is not an EnemyVisualManager!', this);

        let opacity = unkilledEnemyOpacityChangedEvent.data.opacity;
        let selector = '.map_enemy_visual_fade'

        if (unkilledEnemyOpacityChangedEvent.name === StateManager.SIGNALS.UNKILLEDIMPORTANTENEMYOPACITY_CHANGED) {
            selector += '.important';
        } else {
            // Otherwise it will also select all important enemies
            selector += ':not(.important)';
        }

        $(selector).css('opacity', `${opacity}%`);
    }

    /**
     * Called when the user has decided to add/remove aggressiveness borders
     * @private
     */
    _onEnemyAggressivenessBorderChanged(enemyAggressivenessBorderChangedEvent: SignalEvent) {
        console.assert(this instanceof EnemyVisualManager, 'this is not an EnemyVisualManager!', this);

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
        for (let key in enemyMapObjectGroup.objects) {
            let enemy = enemyMapObjectGroup.objects[key];

            if (enemy.id > 0 && enemy.isVisible()) {
                window.requestAnimationFrame(enemy.visual!.buildVisual.bind(enemy.visual));
            }
        }
    }

    /**
     * Called when the user has decided to add/remove dangerous borders
     * @private
     */
    _onEnemyDangerousBorderChanged(enemyDangerousBorderChangedEvent: SignalEvent) {
        console.assert(this instanceof EnemyVisualManager, 'this is not an EnemyVisualManager!', this);

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
        for (let key in enemyMapObjectGroup.objects) {
            let enemy = enemyMapObjectGroup.objects[key];

            if (enemy.id > 0 && enemy.isVisible() && enemy.npc !== null && enemy.npc.dangerous) {
                window.requestAnimationFrame(enemy.visual!.buildVisual.bind(enemy.visual));
            }
        }
    }

    /**
     * Called whenever the user has decided to change the enemy display type
     * @private
     */
    _onEnemyDisplayTypeChanged(enemyDisplayTypeChangedEvent: SignalEvent) {
        console.assert(this instanceof EnemyVisualManager, 'this is not an EnemyVisualManager!', this);

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;

        for (let key in enemyMapObjectGroup.objects) {
            let enemy = enemyMapObjectGroup.objects[key];
            console.assert(enemy instanceof Enemy, 'enemy is not an Enemy', this);
            if (enemy.visual !== null) {
                enemy.visual.setVisualType(enemyDisplayTypeChangedEvent.data.enemyDisplayType);
            }
        }
    }

    /**
     * Called when the mouse has moved over the leaflet map
     * @param organic True if fired from organic source (user moving mouse), false if from a programmatic source
     * @private
     */
    _onLeafletMapMouseMove(mouseMoveEvent: L.LeafletMouseEvent, organic = true) {
        console.assert(this instanceof EnemyVisualManager, 'this is not an EnemyVisualManager!', this);

        if (!this._isMapBeingDragged &&
            !(this.map.getMapState() instanceof EditMapState) &&
            typeof mouseMoveEvent.originalEvent !== 'undefined') {
            let currTime = (new Date()).getTime();

            // Once every 50 ms, calculation is expensive
            if (currTime - this._lastMouseMoveDistanceCheckTime > 50 || !organic) {
                let mouseLayerPoint = this.map.leafletMap.mouseEventToLayerPoint(mouseMoveEvent.originalEvent);

                let hoveredEnemy: Enemy | null = null;
                let minDistance = 1000000;

                let isMdtMappingModeEnabled = getState().getMdtMappingModeEnabled();
                for (let i = 0; i < this._visibleEnemies.length; i++) {
                    let enemy = this._visibleEnemies[i];
                    let isMdt = (isMdtMappingModeEnabled && enemy.is_mdt);

                    if (enemy.id > 0 || isMdt) {
                        let distance = enemy.visual!.checkMouseOver(mouseLayerPoint, false);
                        if (distance < enemy.visual!.cachedRadius * enemy.visual!.cachedRadius) {
                            if (distance < minDistance) {
                                hoveredEnemy = enemy;
                                minDistance = distance;
                            }
                        }
                    }
                }

                if (hoveredEnemy !== this._hoveredEnemy) {
                    let oldManagerId = this._hoveredEnemy ? this._hoveredEnemy.visual!._managedBy : -1;
                    let newManagerId = hoveredEnemy ? (hoveredEnemy.visual!.isHighlighted() ? hoveredEnemy.visual!._managedBy : hoveredEnemy.id) : -1;

                    if (oldManagerId !== newManagerId) {
                        // We moved to a different pack or out of a pack
                        // We need to find the old manager enemy to call _mouseOut on it
                        let oldManager = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!.findMapObjectById(oldManagerId);
                        if (oldManager) oldManager.visual!._mouseOut();

                        // And call _mouseOver on the new enemy
                        if (hoveredEnemy) hoveredEnemy.visual!._mouseOver();
                    } else if (hoveredEnemy) {
                        // Same manager (same pack), just update focus
                        this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!.setFocusedEnemy(hoveredEnemy);
                    }
                    this._hoveredEnemy = hoveredEnemy;
                }

                this._lastMouseMoveDistanceCheckTime = currTime;
                // Cancel any previously set timeouts
                clearTimeout(this._mouseStoppedMovingTimeoutId);
                if (organic) {
                    // Set a new timeout
                    this._mouseStoppedMovingTimeoutId = setTimeout(this._onLeafletMapMouseMove.bind(this, mouseMoveEvent, false), 25);
                }
            }
        }
    }

    /**
     * Called when the user starts dragging the map.
     * @private
     */
    _onLeafletMapMoveStart(mouseMoveEvent: L.LeafletEvent) {
        console.assert(this instanceof EnemyVisualManager, 'this is not an EnemyVisualManager!', this);

        this._isMapBeingDragged = true;
    }

    /**
     * Called when the user is actively dragging the mouse (repeatedly).
     * @private
     */
    _onLeafletMapMove(mouseMoveEvent?: L.LeafletEvent) {
        console.assert(this instanceof EnemyVisualManager, 'this is not an EnemyVisualManager!', this);

        let currentZoomLevel = parseInt(String(getState().getMapZoomLevel()));
        let isMdtMappingModeEnabled = getState().getMdtMappingModeEnabled();

        let currTime = (new Date()).getTime();
        // Once every 100 ms, calculation is expensive
        if (currTime - this._lastMapMoveDistanceCheckTime > 50) {
            let bounds = this.map.leafletMap.getBounds();
            this._visibleEnemies = [];

            for (let i = 0; i < this._allEnemies.length; i++) {
                let enemy = this._allEnemies[i];
                let isMdt = (isMdtMappingModeEnabled && enemy.is_mdt);

                if (enemy.id > 0 || isMdt) {
                    let isVisible = enemy.isVisibleOnScreen(bounds);

                    if (isVisible) {
                        this._visibleEnemies.push(enemy);

                        // If panned into view AND we didn't already refresh the zoom earlier
                        if (enemy.id > 0 && this._enemyVisibilityMap[enemy.id].wasVisible === false &&
                            this._enemyVisibilityMap[enemy.id].lastRefreshedZoomLevel !== currentZoomLevel) {
                            window.requestAnimationFrame(enemy.visual!.refreshSize.bind(enemy.visual));
                            this._enemyVisibilityMap[enemy.id].lastRefreshedZoomLevel = currentZoomLevel;
                        }
                    }

                    // Write new visible state
                    if (enemy.id > 0) {
                        this._enemyVisibilityMap[enemy.id].wasVisible = isVisible;
                    }
                }
            }

            this._enemyMarkerCuller.update(bounds);

            this._lastMapMoveDistanceCheckTime = currTime;
        }
    }

    /**
     * Called when the user stops dragging the mouse.
     * @private
     */
    _onLeafletMapMoveEnd(mouseMoveEvent: L.LeafletEvent) {
        console.assert(this instanceof EnemyVisualManager, 'this is not an EnemyVisualManager!', this);

        // Force a refresh
        this._lastMapMoveDistanceCheckTime = 0;
        this._onLeafletMapMove(mouseMoveEvent);

        this._isMapBeingDragged = false;
    }
}
