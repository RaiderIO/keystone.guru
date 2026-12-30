import {pickHexFromHandlers} from '../colorutil.ts';
import {MAP_OBJECT_GROUP_KILLZONE, c} from '../constants.ts';
import {ChainedPulls} from '../killzonevisuals/chainedpulls.ts';
import {compareKillZoneOrder} from '../models/killzoneorder.ts';
import {MapObjectGroup} from './mapobjectgroup.ts';
import type {SignalEvent} from '../signalable.ts';
import type {KillZonePathSegment} from './killzonepathmapobjectgroup.ts';
import type {EchoMessageUser, RemoteMapObject} from './mapobjectgroup.ts';

/** What it takes to make a deleted pull again. */
export interface RememberedPull {
    attributes: RemoteMapObject;
    enemyIds: number[];
    /** The pull it came after, null for the first pull */
    previousKillZoneId: number | null;
    /** How many pulls came before it */
    position: number;
}

export class KillZoneMapObjectGroup extends MapObjectGroup<KillZone> {
    static SIGNALS = Object.freeze({
        ...MapObjectGroup.SIGNALS,
        KILLZONE_ENEMYREMOVED: 'killzone:enemyremoved',
        KILLZONE_CHANGED: 'killzone:changed',
        KILLZONE_ENEMYADDED: 'killzone:enemyadded',
        KILLZONE_ENEMIESCHANGED: 'killzone:enemieschanged',
        KILLZONE_OVERPULLEDENEMYREMOVED: 'killzone:overpulledenemyremoved',
        KILLZONE_OVERPULLEDENEMYADDED: 'killzone:overpulledenemyadded',
        KILLZONE_OBSOLETEENEMYCHANGED: 'killzone:obsoleteenemychanged',
        KILLZONE_NEW: 'killzone:new',
        KILLZONE_ENEMIESTAKEN: 'killzone:enemiestaken',
        CHAINEDPULLS_CHANGED: 'chainedpulls:changed',
    });

    declare chainedPulls: ChainedPulls;
    /** True once a save has shown that the route now has other pulls than this page. */
    declare _isRouteReplaced: boolean;

    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, MAP_OBJECT_GROUP_KILLZONE, editable);

        this.fa_class = 'fa-bullseye';
        this.chainedPulls = new ChainedPulls();
        this._isRouteReplaced = false;
    }

    /**
     * @inheritDoc
     */
    load() {
        super.load();

        this.refreshChainedPulls();
    }

    /**
     * Marks the pulls that are part of a chain. Call it after anything that changes the order of the pulls or which of
     * them are chained.
     */
    refreshChainedPulls() {
        // Most pulls are still missing during the initial load
        if (!this._initialized) {
            return;
        }

        let killZones = Object.values(this.objects);
        if (!this.chainedPulls.refresh(killZones)) {
            return;
        }

        for (let killZone of killZones) {
            killZone.visual.setChained(this.chainedPulls.includes(killZone));
        }

        this.signal(KillZoneMapObjectGroup.SIGNALS.CHAINEDPULLS_CHANGED);
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects(): RemoteMapObject[] {
        return (getState().getMapContext() as MapContextDungeonRoute | MapContextDungeonRouteSearch).getKillZones();
    }

    loadMapObject(remoteMapObject: RemoteMapObject, layer: L.Layer | null = null, user: EchoMessageUser | null = null): KillZone {
        let mapObject = super.loadMapObject(remoteMapObject, layer, user);

        // If this was received from Echo..
        if (user !== null && remoteMapObject.lat !== null && remoteMapObject.lng !== null) {
            // // Restore the kill area if they created it for us
            this.setLayerToMapObject(this._createLayer(remoteMapObject), mapObject);

            mapObject.redrawConnectionsToEnemies();
        }

        return mapObject;
    }

    /**
     * @inheritDoc
     */
    _createLayer(remoteMapObject: RemoteMapObject): L.Marker | null {
        let layer = null;
        if (remoteMapObject.lat !== null && remoteMapObject.lng !== null) {
            layer = (new LeafletKillZoneMarker()).setLatLng(L.latLng(remoteMapObject.lat, remoteMapObject.lng));
        }
        return layer;
    }

    _onObjectDeleted(objectDeletedEvent: {context: KillZone, data: {mass_delete?: boolean}}) {
        super._onObjectDeleted(objectDeletedEvent);
        let mapObject = objectDeletedEvent.context;

        if (objectDeletedEvent.data.mass_delete === true) {
            this.refreshChainedPulls();
        } else {
            this._closeGapInOrder(mapObject.getIndex());
        }

        mapObject.unregister(KillZone.SIGNALS.KILLZONE_ENEMYREMOVED, this);
        mapObject.unregister(KillZone.SIGNALS.KILLZONE_ENEMYADDED, this);
        mapObject.unregister(KillZone.SIGNALS.KILLZONE_ENEMIESCHANGED, this);
        mapObject.unregister(KillZone.SIGNALS.KILLZONE_OVERPULLEDENEMYREMOVED, this);
        mapObject.unregister(KillZone.SIGNALS.KILLZONE_OVERPULLEDENEMYADDED, this);
        mapObject.unregister(KillZone.SIGNALS.KILLZONE_OBSOLETEENEMYCHANGED, this);
    }

    /**
     * Numbers the pulls again after pulls were deleted, and saves the new order.
     * @param index The lowest index that was deleted
     * @private
     */
    _closeGapInOrder(index: number) {
        let toSave: KillZone[] = [];

        for (let [position, killZone] of this._getKillZonesInOrder().entries()) {
            if (killZone.getIndex() >= index) {
                toSave.push(killZone);
                killZone.setIndex(position + 1);
            }
        }

        this.refreshChainedPulls();

        // If last pull is deleted, we don't need to change anything to pulls ahead of us (indices)
        // View pages receive the delete too, and the server refuses their save
        if (toSave.length > 0 && this.manager.map.options.edit) {
            // Every editor that sees the delete sends this, so any other field could undo somebody else's newer change
            this.massSave(['index', 'color'], null, toSave);
        }
    }

    _createMapObject(layer: L.Marker | null, options: Record<string, any> = {}): KillZone {
        console.assert(this instanceof KillZoneMapObjectGroup, 'this is not a KillZoneMapObjectGroup', this);

        if (getState().getMapContext() instanceof MapContextLiveSession) {
            return new LiveSessionKillZone(this.manager.map, layer);
        }

        return new KillZone(this.manager.map, layer);
    }

    _createNewMapObject(id: number, layer: L.Layer | null, options: Record<string, any>): KillZone {
        let mapObject = super._createNewMapObject(id, layer, options);

        mapObject.register(KillZone.SIGNALS.KILLZONE_ENEMYREMOVED, this, this._onKillZoneEnemyRemoved.bind(this));
        mapObject.register(KillZone.SIGNALS.KILLZONE_ENEMYADDED, this, this._onKillZoneEnemyAdded.bind(this));
        mapObject.register(KillZone.SIGNALS.KILLZONE_ENEMIESCHANGED, this, this._onKillZoneEnemiesChanged.bind(this));
        mapObject.register(KillZone.SIGNALS.KILLZONE_OVERPULLEDENEMYREMOVED, this, this._onKillZoneOverpulledEnemyRemoved.bind(this));
        mapObject.register(KillZone.SIGNALS.KILLZONE_OVERPULLEDENEMYADDED, this, this._onKillZoneOverpulledEnemyAdded.bind(this));
        mapObject.register(KillZone.SIGNALS.KILLZONE_OBSOLETEENEMYCHANGED, this, this._onKillZoneObsoleteEnemyChanged.bind(this));

        return mapObject;
    }

    _onKillZoneEnemyRemoved(killZoneEnemyRemovedEvent: SignalEvent) {
        this.signal(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMYREMOVED, {
            killzone: killZoneEnemyRemovedEvent.context,
            enemy: killZoneEnemyRemovedEvent.data.enemy
        });
        this.signal(KillZoneMapObjectGroup.SIGNALS.KILLZONE_CHANGED, {killzone: killZoneEnemyRemovedEvent.context});
    }

    _onKillZoneEnemyAdded(killZoneEnemyAddedEvent: SignalEvent) {
        this.signal(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMYADDED, {
            killzone: killZoneEnemyAddedEvent.context,
            enemy: killZoneEnemyAddedEvent.data.enemy
        });
        this.signal(KillZoneMapObjectGroup.SIGNALS.KILLZONE_CHANGED, {killzone: killZoneEnemyAddedEvent.context});
    }

    _onKillZoneEnemiesChanged(killZoneEnemiesChangedEvent: SignalEvent) {
        this.signal(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMIESCHANGED, {
            killzone: killZoneEnemiesChangedEvent.context,
            previousForces: killZoneEnemiesChangedEvent.data.previousForces,
            newForces: killZoneEnemiesChangedEvent.data.newForces,
        });
        this.signal(KillZoneMapObjectGroup.SIGNALS.KILLZONE_CHANGED, {killzone: killZoneEnemiesChangedEvent.context});
    }

    _onKillZoneOverpulledEnemyRemoved(killZoneEnemyRemovedEvent: SignalEvent) {
        this.signal(KillZoneMapObjectGroup.SIGNALS.KILLZONE_OVERPULLEDENEMYREMOVED, {
            killzone: killZoneEnemyRemovedEvent.context,
            enemy: killZoneEnemyRemovedEvent.data.enemy
        });
        this.signal(KillZoneMapObjectGroup.SIGNALS.KILLZONE_CHANGED, {killzone: killZoneEnemyRemovedEvent.context});
    }

    _onKillZoneOverpulledEnemyAdded(killZoneEnemyAddedEvent: SignalEvent) {
        this.signal(KillZoneMapObjectGroup.SIGNALS.KILLZONE_OVERPULLEDENEMYADDED, {
            killzone: killZoneEnemyAddedEvent.context,
            enemy: killZoneEnemyAddedEvent.data.enemy
        });
        this.signal(KillZoneMapObjectGroup.SIGNALS.KILLZONE_CHANGED, {killzone: killZoneEnemyAddedEvent.context});
    }

    _onKillZoneObsoleteEnemyChanged(killZoneObsoleteEnemyChangedEvent: SignalEvent) {
        this.signal(KillZoneMapObjectGroup.SIGNALS.KILLZONE_OBSOLETEENEMYCHANGED, {
            killzone: killZoneObsoleteEnemyChangedEvent.context,
            enemy: killZoneObsoleteEnemyChangedEvent.data.enemy
        });
        this.signal(KillZoneMapObjectGroup.SIGNALS.KILLZONE_CHANGED, {killzone: killZoneObsoleteEnemyChangedEvent.context});
    }

    _onObjectChanged(objectChangedEvent: {context: KillZone}) {
        super._onObjectChanged(objectChangedEvent);

        this.refreshChainedPulls();

        this.signal(KillZoneMapObjectGroup.SIGNALS.KILLZONE_CHANGED, {killzone: objectChangedEvent.context});
    }

    /**
     * @returns The pulls in the order the route shows them.
     * @private
     */
    _getKillZonesInOrder(): KillZone[] {
        return (Object.values(this.objects) as KillZone[]).sort(compareKillZoneOrder);
    }

    /**
     * @private
     */
    _findLastKillZone(): KillZone | null {
        console.assert(this instanceof KillZoneMapObjectGroup, 'this is not a KillZoneMapObjectGroup', this);

        return this._getKillZonesInOrder().at(-1) ?? null;
    }

    /**
     * Finds a KillZone in this map object group by its index.
     */
    findKillZoneByIndex(index: number): KillZone | null {
        console.assert(this instanceof KillZoneMapObjectGroup, 'this is not a KillZoneMapObjectGroup', this);
        if (index <= 0) {
            return null;
        }

        let result = null;

        for (let key in this.objects) {
            let objectCandidate = this.objects[key];
            if (objectCandidate.index === index) {
                result = objectCandidate;
                break;
            }
        }

        return result;
    }

    /**
     * Saves the new pull again when creating it failed, see KillZone.retryFailedCreate(). No other pull can be added before
     * it has an id.
     */
    retryFailedCreate(): void {
        this.objects[this._getMapObjectKey(-1)]?.retryFailedCreate();
    }

    /**
     * Creates a whole new pull. When creating the previous one failed, that one is saved again instead.
     * @param enemyIds Any enemies that must be in the pull from the start
     * @param afterKillZone Insert the pull directly behind this pull. Null to insert as the last pull
     */
    createNewPull(enemyIds: number[] = [], afterKillZone: KillZone | null = null): KillZone | null {
        console.assert(this instanceof KillZoneMapObjectGroup, 'this is not a KillZoneMapObjectGroup', this);

        let killZones = this._getKillZonesInOrder();
        let position = afterKillZone === null ? killZones.length : killZones.indexOf(afterKillZone) + 1;

        return this._insertPull(position, enemyIds);
    }

    /**
     * Everything restorePull() needs to make this pull again after it was deleted.
     */
    rememberPull(killZone: KillZone): RememberedPull {
        let location = killZone.layer?.getLatLng() ?? null;
        let killZones = this._getKillZonesInOrder();
        let position = killZones.indexOf(killZone);

        return {
            attributes: {
                color: killZone.color,
                description: killZone.description,
                floor_id: killZone.floor_id,
                lat: location?.lat ?? null,
                lng: location?.lng ?? null,
                chained: killZone.chained,
                spells: killZone.spellIds.map(spellId => ({id: spellId})),
            },
            enemyIds: [...killZone.enemies],
            previousKillZoneId: killZones[position - 1]?.id ?? null,
            position: position,
        };
    }

    /**
     * Makes a deleted pull again, under a new id, with the enemies that are in no other pull by now.
     * @returns Null when no pull can be added right now
     */
    restorePull(pull: RememberedPull): KillZone | null {
        let killZones = this._getKillZonesInOrder();
        let previousPosition = killZones.findIndex(killZone => killZone.id === pull.previousKillZoneId);
        // Without the pull it came after, the same place in the order is the best guess
        let position = previousPosition === -1 ? Math.min(pull.position, killZones.length) : previousPosition + 1;

        let enemyMapObjectGroup = this.manager.getEnemyMapObjectGroup()!;
        let enemyIds = pull.enemyIds.filter(enemyId => enemyMapObjectGroup.findMapObjectById(enemyId)?.getKillZone() === null);

        return this._insertPull(position, enemyIds, pull.attributes);
    }

    /**
     * Adds a pull with this many pulls before it, and saves it along with every pull that changes because of it.
     * @returns Null when no pull can be added right now
     * @private
     */
    _insertPull(position: number, enemyIds: number[], attributes: RemoteMapObject = {}): KillZone | null {
        if (this.warnIfRouteReplaced()) {
            return null;
        }

        if (this.hasPendingObject()) {
            console.warn('KillZoneMapObjectGroup: not adding a pull, another one is still being synced');
            this.retryFailedCreate();
            return null;
        }

        let killZones = this._getKillZonesInOrder();
        let lastKillZone = killZones.at(-1) ?? null;
        let previousKillZone = killZones[position - 1] ?? null;
        // Everything after the new pull moves up
        let movedKillZones = killZones.slice(position);

        // A pull that shares the index of the pull we insert after must end up behind the new pull too
        let shift = movedKillZones[0]?.index === previousKillZone?.index ? 2 : 1;
        for (let killZone of movedKillZones) {
            killZone.index += shift;
        }

        let killZone = this.loadMapObject({
            color: c.map.killzone.polygonOptions.color(lastKillZone !== null ? lastKillZone.color : null),
            floor_id: null, // Only for the killzone location which is not set from a 'new pull'
            lat: null,
            lng: null,
            ...attributes,
            enemies: enemyIds,
            index: (previousKillZone?.index ?? 0) + 1,
            // Bit of a hack, we don't want the synced event to be fired in this case, we only want it _after_ the ID has been
            // set by calling save() below. That will then trigger object:add and the killzone will have it's ID for the UI
            local: true
        });

        let recoloredKillZones: KillZone[] = [];
        // Change the color as necessary - but don't save if we will do it later on
        if ((getState().getMapContext() as MapContextDungeonRoute).getPullGradientApplyAlways()) {
            recoloredKillZones = this.applyPullGradient();
        }

        // The new pull has no id yet, its own save below sends its color
        let toSave = [...new Set([...movedKillZones, ...recoloredKillZones])].filter(candidate => candidate !== killZone);
        if (toSave.length > 0) {
            // Without a move the index stays out: it could undo a reorder of somebody else that is still arriving
            this.massSave(movedKillZones.length > 0 ? ['color', 'index'] : ['color'], null, toSave);
        }

        killZone.save();

        this.signal(KillZoneMapObjectGroup.SIGNALS.KILLZONE_NEW, {newKillZone: killZone});
        return killZone;
    }

    /**
     * Applies the pull gradient to killzones
     * @returns The pulls that got another color
     */
    applyPullGradient(save: boolean = false, saveOnComplete: (() => void) | null = null, saveAdditionalFields: string[] = []): KillZone[] {
        console.assert(this instanceof KillZoneMapObjectGroup, 'this is not a KillZoneMapObjectGroup', this);

        let killZones = this._getKillZonesInOrder();
        let handlers = getState().getPullGradientHandlers();
        let recoloredKillZones: KillZone[] = [];
        for (let [position, killZone] of killZones.entries()) {
            // Prevent division by 0
            let color = pickHexFromHandlers(handlers, killZones.length === 1 ? 50 : (position / killZones.length) * 100);
            // The gradient is always lower case, a color somebody picked need not be
            if (killZone.color.toLowerCase() !== color) {
                recoloredKillZones.push(killZone);
            }
            killZone.color = color;
        }

        if (save) {
            this.massSave(['color'].concat(saveAdditionalFields), saveOnComplete);
        }

        return recoloredKillZones;
    }

    /**
     * Asks for a reload when the route has other pulls than this page. Nothing about a pull may be sent then: it would mix
     * the pulls of this page into the ones that replaced them.
     */
    warnIfRouteReplaced(): boolean {
        if (this._isRouteReplaced) {
            showErrorNotification(lang.get('js.killzone_route_replaced'));
        }

        return this._isRouteReplaced;
    }

    /**
     * @param gone The saved pulls that the server does not have
     * @private
     */
    _areAllPullsReplaced(gone: KillZone[]): boolean {
        // Also those that this save did not send
        let left = Object.values(this.objects).filter(killZone => killZone.id > 0 && !killZone._deleted && !gone.includes(killZone));
        // A single pull is rather one that somebody else just deleted, unless it is all there is
        let isMoreThanADelete = gone.length > 1 || (gone.length === 1 && left.length === 0);

        // Pulls added after the replacement do exist, and have a higher id than every pull from before it
        return isMoreThanADelete && left.every(killZone => gone.every(goneKillZone => killZone.id > goneKillZone.id));
    }

    /**
     * Saves all KillZones using the mass update endpoint.
     * @param onComplete Called when massSave completed
     */
    massSave(fields: string | string[] = '*', onComplete: (() => void) | null = null, killZones: KillZone[] | Record<string, KillZone> = []) {
        console.assert(this instanceof KillZoneMapObjectGroup, 'this is not a KillZoneMapObjectGroup', this);

        if (this.warnIfRouteReplaced()) {
            onComplete?.();
            return;
        }

        // The indices may be among what is about to be saved
        this.refreshChainedPulls();

        // All killzones if not supplied
        if (killZones.length === 0) {
            killZones = this.objects;
        }

        let self = this;
        let savedKillZones: KillZone[] = [];
        let killZonesData: Record<string, any>[] = [];
        let endSaves: ((revision: number | null) => boolean)[] = [];
        for (let key in killZones) {
            let killZone = (killZones as Record<string, KillZone>)[key];

            // Only those that can be saved, and not one whose delete may already have removed it server-side
            if (killZone.id > 0 && !killZone._deleted && !killZone._isDeleteInFlight) {
                savedKillZones.push(killZone);
                let data = killZone.getSaveData(fields);
                killZonesData.push(data);
                endSaves.push(killZone.trackSave(data));
            }
        }

        let endAllSaves = (revisions: (number | null)[]) => {
            let replaced = savedKillZones.filter((killZone, position) => endSaves[position]?.(revisions[position] ?? null));
            endSaves = [];
            // Not as part of the mass save: that keeps the sidebar from putting the rows in the new order
            replaced.filter(killZone => !killZone._deleted).forEach(killZone => killZone.setSynced(true));
        };

        $.ajax({
            type: 'PUT',
            url: `/ajax/${getState().getMapContext().getPublicKey()}/${MAP_OBJECT_GROUP_KILLZONE}/mass`,
            dataType: 'json',
            data: {
                killzones: killZonesData
            },
            success: function (json) {
                endAllSaves(json.killzone_order_revisions ?? []);

                // The server answers null for a pull it does not have
                let gone = savedKillZones.filter((killZone, position) => json.killzone_ids?.[position] === null);
                // The answer to a delete of our own removes the pull itself
                let deletedByOthers = gone.filter(killZone => !killZone._deleted && !killZone._isDeleteInFlight);

                if (self._areAllPullsReplaced(deletedByOthers)) {
                    self._isRouteReplaced = true;
                    self.warnIfRouteReplaced();
                    return;
                }

                // The total was counted without a pull whose own save was still on its way, and that answer has no total
                let answer = killZonesData.some(data => data.enemies !== undefined) ? json : _.omit(json, 'enemy_forces');

                let deletedIds: number[] = [];
                for (let killZone of savedKillZones) {
                    // Both calls below would draw a pull that was deleted during the request on the map again
                    if (killZone._deleted || gone.includes(killZone)) {
                        deletedIds.push(killZone.id);
                        continue;
                    }

                    killZone.setSynced(true, true);
                    killZone.onSaveSuccess(answer, true);
                }

                // A new order runs the lines between other pulls. Lines to a deleted pull are older than the ones its
                // delete has already drawn
                let killZonePaths: KillZonePathSegment[] | undefined = json.killzone_paths;
                if (killZonePaths !== undefined &&
                    !killZonePaths.some(path => !Array.isArray(path) && deletedIds.includes(path.to_kill_zone_id!))) {
                    self.manager.getKillZonePathMapObjectGroup()?.refresh(killZonePaths);
                }

                // Last: this renumbers the pulls that are left and saves them. The delete event may still be on its way,
                // or never arrive
                if (deletedByOthers.length > 0) {
                    let lowestIndex = Math.min(...deletedByOthers.map(killZone => killZone.getIndex()));
                    for (let killZone of deletedByOthers) {
                        killZone.localDelete(true);
                        killZone.cleanup();
                    }
                    self._closeGapInOrder(lowestIndex);
                }
            },
            complete: function () {
                // Still there when the save failed
                endAllSaves([]);

                if (typeof onComplete === 'function') {
                    onComplete();
                }
            }
        });
    }

    /**
     * Checks if a specific enemy is killed by any kill zone.
     */
    isEnemyKilled(enemyId: number): boolean {
        let result = false;

        for (let key in this.objects) {
            let killZone = this.objects[key];
            if (killZone.enemies.includes(enemyId) || (
                killZone instanceof LiveSessionKillZone && killZone.getOverpulledEnemies().includes(enemyId)
            )) {
                result = true;
                break;
            }
        }

        return result;
    }

    /**
     * Checks if the user has killed all required enemies, if not, returns false. True otherwise
     */
    hasKilledAllRequiredEnemies(): boolean {
        let result = true;

        let enemyMapObjectGroup = this.manager.getEnemyMapObjectGroup()!;
        let mapContext = getState().getMapContext();

        for (let key in enemyMapObjectGroup.objects) {
            let enemy = enemyMapObjectGroup.objects[key];
            // If this enemy SHOULD have been killed by the user
            if (enemy.required &&
                // If not teeming, OR if enemy is teeming AND we're teeming, or inverse that. THEN this enemy counts, otherwise it does not
                (enemy.teeming === null || (enemy.teeming === 'visible' && mapContext.getTeeming()) || (enemy.teeming === 'hidden' && !mapContext.getTeeming()))
            ) {
                // But if it's not..
                if (!this.isEnemyKilled(enemy.id)) {
                    // console.warn(`Has not killed enemy ${enemy.id}!`);
                    result = false;
                    break;
                }
            }
        }

        return result;
    }

    /**
     * Deletes all kill zones in this route
     */
    deleteAll(callback: (() => void) | null = null) {
        if (this.warnIfRouteReplaced()) {
            return;
        }

        let self = this;

        $.ajax({
            type: 'POST',
            url: `/ajax/${getState().getMapContext().getPublicKey()}/${MAP_OBJECT_GROUP_KILLZONE}`,
            dataType: 'json',
            data: {
                _method: 'DELETE',
                confirm: 'yes',
            },
            success: function (json) {
                let killZoneObjectsReversed = _.values(self.objects).reverse();
                for (let i = 0; i < killZoneObjectsReversed.length; i++) {
                    let killZone = killZoneObjectsReversed[i];
                    killZone.localDelete(true);
                    killZone.onDeleteSuccess(json, true);
                }

                let killZonePathMapObjectGroup = self.manager.getKillZonePathMapObjectGroup()!;
                killZonePathMapObjectGroup.refresh([]);

                if (callback !== null && typeof callback === 'function') {
                    callback();
                }

                showSuccessNotification(lang.get('js.delete_all_pulls_successful'));
            }
        });
    }

    // _fetchSuccess(response) {
    //     // no super call, we're handling this by ourselves
    //     console.assert(this instanceof KillZoneMapObjectGroup, 'this is not a KillZoneMapObjectGroup', this);
    //
    //     if (!this.initialized) {
    //         let killZones = getState().getMapContext().getKillZones();
    //
    //         // Now draw the enemies on the map, if any
    //         for (let index in killZones) {
    //             // Only if actually set
    //             if (killZones.hasOwnProperty(index)) {
    //                 let killZone = killZones[index];
    //                 // Only restore enemies for the current floor
    //                 this._loadMapObject(killZone);
    //             }
    //         }
    //
    //         this.initialized = true;
    //
    //         this.signal(MapObjectGroup.SIGNALS.LOADCOMPLETE);
    //     } else {
    //         // Show any killzones that are on the new floor
    //         for (let index in this.objects) {
    //             if (this.objects.hasOwnProperty(index)) {
    //                 let killZone = this.objects[index];
    //                 // Re-set the enemy list
    //                 killZone.setEnemies([...killZone.enemies]);
    //
    //                 // Only display the kill zone's kill area if it's on our current floor
    //                 if (killZone.layer !== null && killZone.floor_id === getState().getCurrentFloor().id) {
    //                     this.setMapObjectVisibility(killZone, true);
    //                 }
    //             }
    //         }
    //
    //         this.setVisibility(true);
    //     }
    // }
}
