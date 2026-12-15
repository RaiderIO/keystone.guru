// @ts-nocheck
import {NUMBER_STYLE_ENEMY_FORCES, NUMBER_STYLE_PERCENTAGE, c} from '../constants.js';
import {DungeonMap} from '../dungeonmap.js';
import {KillZoneGeometry} from '../killzonevisuals/killzonegeometry.js';
import {KillZoneVisual} from '../killzonevisuals/killzonevisual.js';
import {MapContext} from '../mapcontext/mapcontext.js';
import {KillZoneMapObjectGroup} from '../mapobjectgroups/killzonemapobjectgroup.js';
import {StateManager} from '../statemanager.js';
import {getCenteroid, getFormattedPercentage} from '../util.js';
import {Attribute} from './attribute.ts';
import {Enemy} from './enemy.js';
import {MapObject} from './mapobject.ts';

export let LeafletKillZoneIcon = L.divIcon({
    html: '<i class="fas fa-bullseye"></i>',
    iconSize: [30, 30],
    className: 'marker_div_icon_font_awesome marker_div_icon_killzone'
});

export let LeafletKillZoneIconEditMode = L.divIcon({
    html: '<i class="fas fa-bullseye"></i>',
    iconSize: [30, 30],
    className: 'marker_div_icon_font_awesome marker_div_icon_killzone killzone_icon_big leaflet-edit-marker-selected'
});

export let LeafletKillZoneMarker = L.Marker.extend({
    options: {
        icon: LeafletKillZoneIcon
    }
});

// $(function () {
L.Draw.KillZone = L.Draw.Marker.extend({
    statics: {
        TYPE: 'killzone'
    },
    options: {
        icon: LeafletKillZoneIcon
    },
    initialize: function (map, options) {
        // Save the type so super can fire, need to do this as cannot do this.TYPE :(
        this.type = L.Draw.KillZone.TYPE;
        L.Draw.Feature.prototype.initialize.call(this, map, options);
    }
});

// });

export class KillZone extends MapObject {
    static SIGNALS = Object.freeze({
        ...MapObject.SIGNALS,
        KILLZONE_ENEMYREMOVED: 'killzone:enemyremoved',
        KILLZONE_ENEMYADDED: 'killzone:enemyadded',
        KILLZONE_ENEMIESCHANGED: 'killzone:enemieschanged',
        KILLZONE_SPELLSCHANGED: 'killzone:spellschanged',
        KILLZONE_CHANGED: 'killzone:changed',
        KILLZONE_OVERPULLEDENEMYADDED: 'killzone:overpulledenemyadded',
        KILLZONE_OVERPULLEDENEMYREMOVED: 'killzone:overpulledenemyremoved',
        KILLZONE_OBSOLETEENEMYCHANGED: 'killzone:obsoleteenemychanged',
    });

    constructor(map, layer) {
        super(map, layer, {name: 'killzone', has_route_model_binding: true});

        let self = this;
        this.id = 0;
        this.floor_id = null;
        this.label = 'KillZone';
        this.color = '#000'; // This is just a default that should never be used anywhere
        this.description = '';
        this.index = 0;
        // List of IDs of selected enemies
        this.enemies = [];
        this.spellIds = [];
        this.spells = [];
        /** @type {KillZoneVisual} */
        this.visual = this._createVisual(map);
        this._isBulkUpdating = false;
        // Bumped on every change to this.enemies
        this._enemiesRevision = 0;

        this.setSynced(false);

        this.register(MapObject.SIGNALS.OBJECT_CHANGED, this, function (objectChangedEvent) {
            self.redrawConnectionsToEnemies();
        });

        this.map.register([DungeonMap.SIGNALS.MAP_REFRESH], this, function (shownHiddenEvent) {
            self.redrawConnectionsToEnemies();
        });

        // Disconnect any enemies from us if they were teeming, but the new state is not teeming
        getState().getMapContext().register(MapContext.SIGNALS.TEEMING_CHANGED, this, function (teemingChangedEvent) {
            let teeming = teemingChangedEvent.data.teeming;

            // If we're visible for teeming, and we're now no longer teeming, remove ourselves from our current killzone
            let enemyMapObjectGroup = self.map.mapObjectGroupManager.getEnemyMapObjectGroup();
            let hasRemovedEnemy = false;
            let currentEnemies = [...self.enemies];
            for (let i = 0; i < currentEnemies.length; i++) {
                let enemyId = currentEnemies[i];
                let enemy = enemyMapObjectGroup.findMapObjectById(enemyId);
                if (enemy !== null && enemy.teeming === 'visible' && !teeming) {
                    self._removeEnemy(enemy);
                    hasRemovedEnemy = true;
                }
            }

            // Commit changes if necessary
            if (hasRemovedEnemy) {
                self.save();
                self.redrawConnectionsToEnemies();
            }
        });

        // // External change (due to delete mode being started, for example)
        this.map.register(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this, this._mapStateChanged.bind(this));

        getState().register(StateManager.SIGNALS.MAPZOOMLEVEL_CHANGED, this, this._mapZoomLevelChanged.bind(this));
        getState().register(StateManager.SIGNALS.KILLZONESNUMBERSTYLE_CHANGED, this, this._numberStyleChanged.bind(this));
        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup();
        // There is no killzone map object group when a page hides it
        // (e.g. Explore mode's view.blade.php), which happens for the throwaway KillZone that
        // EditKillZoneEnemySelection.isEnemySelectable() constructs purely to reuse its filter logic.
        if (killZoneMapObjectGroup) {
            killZoneMapObjectGroup.register(KillZoneMapObjectGroup.SIGNALS.KILLZONE_CHANGED, this, this._onKillZoneChanged.bind(this));
        }
    }

    /**
     * @param {DungeonMap} map
     * @returns {KillZoneVisual}
     * @protected
     */
    _createVisual(map) {
        return new KillZoneVisual(map, this);
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force) {
        console.assert(this instanceof KillZone, 'this is not a KillZone', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        let self = this;

        return this._cachedAttributes = super._getAttributes(force).concat([
            new Attribute({
                name: 'floor_id',
                type: 'int',
                edit: false, // Not directly changeable by user
            }),
            new Attribute({
                name: 'color',
                type: 'color',
                setter: this._setColor.bind(this),
                default: this._getColorDefault.bind(this)
            }),
            new Attribute({
                name: 'description',
                type: 'text',
                edit: false, // Not directly changeable by user
                default: null
            }),
            new Attribute({
                name: 'lat',
                type: 'float',
                edit: false,
                getter: function () {
                    return self.layer !== null ? self.layer.getLatLng().lat : null;
                },
                default: 0
            }),
            new Attribute({
                name: 'lng',
                type: 'float',
                edit: false,
                getter: function () {
                    return self.layer !== null ? self.layer.getLatLng().lng : null;
                },
                default: 0
            }),
            new Attribute({
                name: 'index',
                type: 'int',
                edit: false,
                setter: this.setIndex.bind(this),
                default: 1
            }),
            new Attribute({
                name: 'enemies',
                type: 'array',
                edit: false,
                default: [],
                setter: this._setEnemiesFromRemote.bind(this),
            }),
            new Attribute({
                name: 'spells',
                type: 'array',
                edit: false,
                default: [],
                setter: this._setSpellsFromRemote.bind(this),
                getter: function () {
                    return self.spellIds;
                }
            }),
            new Attribute({
                name: 'killzone_paths',
                type: 'array',
                edit: false,
                default: undefined,
            }),
        ]);
    }

    /**
     * @inheritDoc
     **/
    loadRemoteMapObject(remoteMapObject, parentAttribute = null) {
        super.loadRemoteMapObject(remoteMapObject, parentAttribute);

        // Hide the layer of the killzone
        if (remoteMapObject.hasOwnProperty('floor_id')) {
            this.setDefaultVisible(remoteMapObject.floor_id === getState().getCurrentFloor().id);
        }
    }

    /**
     * @inheritDoc
     */
    _getSaveRevision() {
        return this._enemiesRevision;
    }

    /**
     * Only the server-assigned id: the rest echoes what was sent, and color/index may also have changed locally through
     * KillZoneMapObjectGroup.massSave(), which does not go through save().
     * @inheritDoc
     */
    _getOutdatedSaveResponseToApply(json) {
        return {id: json.id};
    }

    /**
     * Sets the color for the killzone.
     * @param color
     */
    _setColor(color) {
        console.assert(this instanceof KillZone, 'this was not a KillZone', this);

        this.color = color || this._getColorDefault();
    }

    /**
     *
     * @returns {string}
     * @protected
     */
    _getColorDefault() {
        return c.map.killzone.defaultColor();
    }

    /**
     *
     * @param remoteEnemies
     */
    _setEnemiesFromRemote(remoteEnemies) {
        console.assert(this instanceof KillZone, 'this is not a KillZone', this);

        // Reconstruct the enemies we're coupled with in a format we expect
        if (typeof remoteEnemies === 'undefined') {
            return;
        }

        // Check if the remote enemies differ in one shape or form of our current list
        let enemiesEqual = this.enemies.length === remoteEnemies.length;
        let enemies = [];
        for (let i = 0; i < remoteEnemies.length; i++) {
            let enemyId = remoteEnemies[i];
            enemies.push(enemyId);

            // If we haven't already signified the enemies are not equal
            // If we do not have an enemy at this index or if the enemy's ID at this index is not the same
            if (enemiesEqual && (!this.enemies.hasOwnProperty(i) || this.enemies[i] !== enemyId)) {
                enemiesEqual = false;
            }
        }

        // Do not unnecessarily call this function - it can be heavy
        if (!enemiesEqual) {
            let enemiesRevision = this._enemiesRevision;
            this.setEnemies(enemies);
            // Enemies received from the server are not local changes that still need saving
            this._enemiesRevision = enemiesRevision;
        }
    }

    /**
     *
     * @param {Object} remoteSpells
     * @private
     */
    _setSpellsFromRemote(remoteSpells) {
        console.assert(this instanceof KillZone, 'this is not a KillZone', this);

        if (typeof remoteSpells === 'undefined') {
            return;
        }

        let spellIds = remoteSpells.map(remoteSpell => parseInt(remoteSpell.id));

        // Do not unnecessarily call this function - it can be heavy
        if (_.isEqual([...this.spellIds].sort(), [...spellIds].sort())) {
            return;
        }

        this.setSpells(spellIds);
    }

    /**
     * An enemy that was added to us has now detached itself.
     * @param enemyDetachedEvent
     * @private
     */
    _enemyDetached(enemyDetachedEvent) {
        console.assert(this instanceof KillZone, 'this was not a KillZone', this);

        // Only remove it when it concerns us
        if (enemyDetachedEvent.data.previous === null ||
            enemyDetachedEvent.data.previous.id === this.id) {
            this._removeEnemy(enemyDetachedEvent.context);
            // The bulk update redraws once when it finishes
            if (!this._isBulkUpdating) {
                this.redrawConnectionsToEnemies();
            }
        }
    }

    /**
     * Hook called after an enemy was added to this pull, so subclasses ({@see LiveSessionKillZone}) can wire up extra
     * listeners (e.g. obsolete state changes). No-op by default.
     * @param {Enemy} enemy
     * @protected
     */
    _onEnemyAdded(enemy) {
    }

    /**
     * Hook called after an enemy left this pull, so subclasses ({@see LiveSessionKillZone}) can tear down the
     * listeners set up in {@see _onEnemyAdded}. No-op by default.
     * @param {Enemy} enemy
     * @protected
     */
    _onEnemyRemoved(enemy) {
    }

    /**
     * Removes an enemy from this killzone.
     * @param {Enemy} enemy The enemy object to remove.
     * @private
     */
    _removeEnemy(enemy) {
        console.assert(this instanceof KillZone, 'this was not a KillZone', this);

        // Deselect if necessary
        let externalChange = enemy.getKillZone() === null || enemy.getKillZone().id !== this.id;
        // console.warn(`KZ ${this.id} (${this.index}) removing enemy ${enemy.id} (${enemy.npc.name}) (external: ${externalChange})`);
        if (!externalChange) {
            enemy.setKillZone(null);
        }

        let index = $.inArray(enemy.id, this.enemies);
        if (index !== -1) {
            // Remove it
            let deleted = this.enemies.splice(index, 1);
            this._enemiesRevision++;
            if (deleted.length === 1) {
                let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup();
                /** @type {Enemy} */
                let enemy = enemyMapObjectGroup.findMapObjectById(deleted[0]);
                // This enemy left us, no longer interested in it
                enemy.unregister(Enemy.SIGNALS.KILLZONE_DETACHED, this);
                this._onEnemyRemoved(enemy);
            }
            if (!this._isBulkUpdating) {
                this.signal(KillZone.SIGNALS.KILLZONE_ENEMYREMOVED, {enemy: enemy});
            }
        }

        // If the enemy we're removing from the pull is the real one
        if (!externalChange && enemy.isAwakenedNpc() && !enemy.isLinkedToLastBoss()) {
            // If we're detaching this awakened enemy from a pull, show the other
            let linkedAwakenedEnemy = enemy.getLinkedAwakenedEnemy();
            if (linkedAwakenedEnemy !== null) {
                /** @type {Enemy} */
                let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup();

                let finalBoss = enemyMapObjectGroup.getFinalBoss();

                // Link it to the same pull as the final boss is part of
                if (finalBoss !== null && finalBoss.getKillZone() instanceof KillZone) {
                    // Add it to the target kill zone and save it; you cannot kill it twice
                    let finalBossKillZone = finalBoss.getKillZone();
                    finalBossKillZone._addEnemy(linkedAwakenedEnemy);
                    finalBossKillZone.save();
                }

                // Show the awakened enemy that's near the boss
                enemyMapObjectGroup.setMapObjectVisibility(linkedAwakenedEnemy, true);
            }
        }
    }

    /**
     * Adds an enemy to this kill zone.
     * @param {Enemy} enemy The enemy object to add.
     * @private
     */
    _addEnemy(enemy) {
        console.assert(this instanceof KillZone, 'this was not a KillZone', this);
        // console.warn(`KZ ${this.id} (${this.index}) adding enemy ${enemy.id} (${enemy.npc.name})`);

        enemy.setKillZone(this);
        // Add it, but don't double add it
        if ($.inArray(enemy.id, this.enemies) === -1) {
            this.enemies.push(enemy.id);
            this._enemiesRevision++;

            // We're interested in knowing when this enemy has detached itself (by assigning to another killzone, for example)
            enemy.register(Enemy.SIGNALS.KILLZONE_DETACHED, this, this._enemyDetached.bind(this));
            this._onEnemyAdded(enemy);
            if (!this._isBulkUpdating) {
                this.signal(KillZone.SIGNALS.KILLZONE_ENEMYADDED, {enemy: enemy});
            }
        }

        // If the enemy we're adding to the pull is the real one, not the one attached to a pack with the final boss
        if (enemy.isAwakenedNpc() && enemy.enemy_pack_id === null) {
            // If we're attaching this awakened enemy to a pull, deselect the other
            let linkedAwakenedEnemy = enemy.getLinkedAwakenedEnemy();
            if (linkedAwakenedEnemy !== null) {
                if (linkedAwakenedEnemy.getKillZone() instanceof KillZone) {
                    // Remove it from the target kill zone and save it; you cannot kill it twice
                    let linkedAwakenedEnemyKillZone = linkedAwakenedEnemy.getKillZone();
                    linkedAwakenedEnemyKillZone._removeEnemy(linkedAwakenedEnemy);
                    linkedAwakenedEnemyKillZone.save();
                }

                // Hide the awakened enemy that's near the boss
                let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup();
                enemyMapObjectGroup.setMapObjectVisibility(linkedAwakenedEnemy, false);
            }
        }
    }

    /**
     * Detaches this killzone from all its enemies.
     * @private
     */
    _detachFromEnemies() {
        console.assert(this instanceof KillZone, 'this was not a KillZone', this);

        this.removeExistingConnectionsToEnemies();

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup();
        // Copy enemies array as we're making changes in it by removing enemies
        let currentEnemies = [...this.enemies];
        for (let i = 0; i < currentEnemies.length; i++) {
            let enemyId = currentEnemies[i];
            /** @type Enemy */
            let enemy = enemyMapObjectGroup.findMapObjectById(enemyId);
            // When found, actually detach it
            if (enemy !== null) {
                enemy.setKillZone(null);
            }
        }
    }

    /**
     * Triggered when an enemy was selected by the user when edit mode was enabled.
     * @param {object} enemySelectedEvent The event that was triggered when an enemy was selected (or de-selected).
     * Will add/remove the enemy to the list to be redrawn.
     */
    _enemySelected(enemySelectedEvent) {
        let enemy = enemySelectedEvent.data.enemy;
        let ignorePackBuddies = enemySelectedEvent.data.ignorePackBuddies;
        console.assert(enemy instanceof Enemy, 'enemy is not an Enemy', enemy);
        console.assert(this instanceof KillZone, 'this is not a KillZone', this);

        // Only when we're saved
        if (this.id === 0) {
            console.warn('Not handling _enemySelected; killzone not (yet) saved!', this, enemy.id);
            return;
        }

        let index = $.inArray(enemy.id, this.enemies);
        // Already exists, user wants to deselect the enemy
        let removed = index >= 0;

        // Keep track of the killzone it may have been attached to, we need to refresh it ourselves here since then
        // the actions only get done once. If the previous enemy was part of a pack of 10 enemies, which were part of
        // the same killzone, it would otherwise send 10 save messages (if this.save() was part of killzone:detached
        // logic. By removing that there and adding it here, we get one clean save message.
        let previousKillZone = enemy.getKillZone();
        /** @type {{killZone: KillZone, previousForces: Number}[]} */
        let losingKillZones = [];

        // If the enemy was part of a pack..
        if (enemy.enemy_pack_id !== 0 && !ignorePackBuddies) {
            let packBuddies = enemy.getPackBuddies();
            packBuddies.push(enemy);

            // Every killzone:enemyadded/enemyremoved fans out to a killzone:changed, which rebinds the
            // permanent tooltip of every later pull and updates every sidebar row; collapse the pack
            // into the single killzone:enemieschanged that all of those listeners also handle.
            let previousForces = this.getEnemyForces();
            this._isBulkUpdating = true;

            // Each pull the buddies are taken from signals and redraws once, not once per buddy
            if (!removed) {
                losingKillZones = this._getOtherKillZonesOfEnemies(packBuddies, enemy.enemy_pack_id).map(killZone => {
                    killZone._isBulkUpdating = true;
                    return {killZone: killZone, previousForces: killZone.getEnemyForces()};
                });
            }

            // Add all enemies in the pack to this killzone as well
            for (let i = 0; i < packBuddies.length; i++) {
                let packBuddy = packBuddies[i];
                // If we should couple the enemy in addition to our own..
                if (packBuddy.enemy_pack_id === enemy.enemy_pack_id) {
                    // Remove it too if we should
                    this._addOrRemoveEnemy(packBuddy, removed);
                }
            }

            this._isBulkUpdating = false;

            for (let i = 0; i < losingKillZones.length; i++) {
                let losingKillZone = losingKillZones[i].killZone;
                losingKillZone._isBulkUpdating = false;
                losingKillZone.signal(KillZone.SIGNALS.KILLZONE_ENEMIESCHANGED, {
                    previousForces: losingKillZones[i].previousForces,
                    newForces: losingKillZone.getEnemyForces()
                });
            }

            this.signal(KillZone.SIGNALS.KILLZONE_ENEMIESCHANGED, {previousForces: previousForces, newForces: this.getEnemyForces()});
        } else {
            this._addOrRemoveEnemy(enemy, removed);
        }

        this.redrawConnectionsToEnemies();

        // The previous killzone lost a member, we have to notify it and save it
        let killZonesToRedraw = losingKillZones.map(losingKillZone => losingKillZone.killZone);
        if (previousKillZone !== null && previousKillZone.id !== this.id && !killZonesToRedraw.includes(previousKillZone)) {
            killZonesToRedraw.push(previousKillZone);
        }

        for (let i = 0; i < killZonesToRedraw.length; i++) {
            killZonesToRedraw[i].redrawConnectionsToEnemies();
        }
    }

    /**
     * The distinct pulls other than this one that the given enemies of a pack are currently part of.
     * @param {Enemy[]} enemies
     * @param {Number} enemyPackId
     * @returns {KillZone[]}
     * @private
     */
    _getOtherKillZonesOfEnemies(enemies, enemyPackId) {
        let result = [];

        for (let i = 0; i < enemies.length; i++) {
            let killZone = enemies[i].enemy_pack_id === enemyPackId ? enemies[i].getKillZone() : null;
            if (killZone !== null && killZone.id !== this.id && !result.includes(killZone)) {
                result.push(killZone);
            }
        }

        return result;
    }

    /**
     *
     * @param enemy
     * @param removed
     * @private
     */
    _addOrRemoveEnemy(enemy, removed) {
        if (removed) {
            this._removeEnemy(enemy);
        } else {
            this._addEnemy(enemy);
        }
    }

    /**
     * Called when enemy selection for this killzone has changed (started/finished)
     * @param {Object} mapStateChangedEvent
     * @private
     */
    _mapStateChanged(mapStateChangedEvent) {
        console.assert(this instanceof KillZone, 'this is not a KillZone', this);

        let previousState = mapStateChangedEvent.data.previousMapState;
        let newState = mapStateChangedEvent.data.newMapState;
        if (previousState instanceof EnemySelection || newState instanceof EnemySelection) {
            let wasSelected = previousState instanceof EnemySelection && previousState.getMapObject()?.id === this.id;
            let isSelected = newState instanceof EnemySelection && newState.getMapObject()?.id === this.id;

            // The only visual that differs between the two states is the selected pull's own polygon
            // (redrawConnectionsToEnemies() switches to an antPath for it); redrawing the other pulls
            // costs three addLayer and up to three removeLayer calls each for an identical result.
            if (wasSelected || isSelected) {
                this.redrawConnectionsToEnemies();
            }

            if (this.map.options.edit) {
                if (wasSelected) {
                    // Unreg if we were listening
                    previousState.unregister(EnemySelection.SIGNALS.ENEMYSELECTION_ENEMYSELECTED, this);
                }

                if (isSelected) {
                    // Reg for changes to our killzone if necessary
                    newState.register(EnemySelection.SIGNALS.ENEMYSELECTION_ENEMYSELECTED, this, this._enemySelected.bind(this));
                }
            }
        }
    }

    /**
     *
     * @param {Object} mapZoomLevelChangedEvent
     * @private
     */
    _mapZoomLevelChanged(mapZoomLevelChangedEvent) {
        console.assert(this instanceof KillZone, 'this is not a KillZone', this);

        // // Only if we actually have a tooltip to refresh
        if (this.isVisible()) {
            let currZoomLevel = parseInt(mapZoomLevelChangedEvent.data.mapZoomLevel);
            let prevZoomLevel = parseInt(mapZoomLevelChangedEvent.data.previousMapZoomLevel);

            let currentFloorPercentageDisplayZoom = c.map.killzone.getCurrentFloorPercentageDisplayZoom();
            // Don't do any unnecessary redrawings, they are costly
            if (// Zoomed out
                (prevZoomLevel === currentFloorPercentageDisplayZoom && prevZoomLevel > currZoomLevel) ||
                // Zoomed in
                (currZoomLevel === currentFloorPercentageDisplayZoom && currZoomLevel > prevZoomLevel)
            ) {
                this.redrawConnectionsToEnemies();
            }
        }
    }

    /**
     *
     * @param numberStyleChangedEvent
     * @private
     */
    _numberStyleChanged(numberStyleChangedEvent) {
        console.assert(this instanceof KillZone, 'this is not a KillZone', this);

        // Only if we actually have a tooltip to refresh
        if (this.isVisible()) {
            this.redrawConnectionsToEnemies();
        }
    }

    /**
     *
     * @param killZoneChangedEvent
     * @private
     */
    _onKillZoneChanged(killZoneChangedEvent) {
        console.assert(this instanceof KillZone, 'this is not a KillZone', this);
        // Refresh percentages of killzone text should the need arise
        if (killZoneChangedEvent.data.killzone.index < this.index &&
            getState().getMapZoomLevel() >= c.map.killzone.getCurrentFloorPercentageDisplayZoom()) {
            this.bindTooltip();
        }
    }

    /**
     * The points the outline of this pull wraps around for the given enemies on the current floor.
     * @param {Number[]} enemyIds
     * @returns {{latLngs: Array, labelDirection: String}}
     * @private
     */
    _getVisiblePoints(enemyIds) {
        let killArea = this.layer !== null && this.floor_id !== null ?
            {floorId: this.floor_id, lat: this.layer.getLatLng().lat, lng: this.layer.getLatLng().lng} :
            null;

        return KillZoneGeometry.getPoints(this.map, enemyIds, getState().getCurrentFloor().id, killArea);
    }

    /**
     * Get the LatLngs of all enemies that are visible on the current floor.
     * @param {Array} enemyIds
     * @returns {[]}
     * @private
     */
    _getVisibleEntitiesLatLngs(enemyIds) {
        console.assert(this instanceof KillZone, 'this is not a KillZone', this);

        return this._getVisiblePoints(enemyIds).latLngs;
    }

    /**
     * @returns {L.LayerGroup}
     */
    getVisualLayerGroup() {
        return this.map.mapObjectGroupManager.getKillZoneMapObjectGroup().layerGroup;
    }

    /**
     * @returns {{latLngs: Array, labelDirection: String}}
     */
    getVisualPoints() {
        return this._getVisiblePoints(this.enemies);
    }

    /**
     * @returns {Number}
     */
    getVisualMargin() {
        return c.map.killzone.margin;
    }

    /**
     * @returns {Object}
     */
    getVisualPolygonOptions() {
        return $.extend({}, c.map.killzone.polygonOptions, {color: this.color, fillColor: this.color});
    }

    /**
     * The pull number, followed by the cumulative enemy forces when zoomed in far enough.
     * @returns {{text: String, color: String, spells: Spell[]}}
     */
    getVisualLabel() {
        let text = this.index + '';
        let state = getState();

        // For speedruns, stop here and don't add anything else
        if (!state.getMapContext().isDungeonSpeedrunEnabled() &&
            state.getMapZoomLevel() >= c.map.killzone.getCurrentFloorPercentageDisplayZoom()) {
            if (state.getKillZonesNumberStyle() === NUMBER_STYLE_PERCENTAGE) {
                let enemyForcesCumulativePercent = getFormattedPercentage(this.getEnemyForcesCumulative(), this.map.enemyForcesManager.getEnemyForcesRequired());
                text += ` - ${enemyForcesCumulativePercent}%`;
            } else if (state.getKillZonesNumberStyle() === NUMBER_STYLE_ENEMY_FORCES) {
                text += ` - ${this.getEnemyForcesCumulative()}/${this.map.enemyForcesManager.getEnemyForcesRequired()}`;
            }
        }

        return {text: text, color: this.color, spells: this.spells};
    }

    /**
     * @inheritDoc
     */
    isEditable() {
        return false;
    }

    /**
     * @inheritDoc
     */
    isDeletable() {
        return false;
    }

    /**
     * @inheritDoc
     */
    isEditableByPopup() {
        return false;
    }

    /**
     * Checks if this kill zone has a kill area or not.
     * @returns {boolean}
     */
    hasKillArea() {
        return this.layer !== null;
    }

    /**
     * Checks if this kill zone should be visible or not.
     * @returns {boolean|boolean}
     */
    isKillAreaVisible() {
        return this.hasKillArea() && getState().getCurrentFloor().id === this.floor_id;
    }

    /**
     * Removes the kill area from this kill zone and saves it without one.
     */
    removeKillArea() {
        console.assert(this instanceof KillZone, 'this is not a KillZone', this);

        this.map.mapObjectGroupManager.getKillZoneMapObjectGroup().setLayerToMapObject(null, this);

        this.floor_id = null;
        this.redrawConnectionsToEnemies();
        this.save();
    }

    /**
     * Checks if this kill zone kills the last boss or not.
     * @return {boolean}
     */
    isLinkedToLastBoss() {
        let result = false;

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup();
        for (let i = 0; i < this.enemies.length; i++) {
            let enemy = enemyMapObjectGroup.findMapObjectById(this.enemies[i]);
            if (enemy !== null && enemy.isLastBoss()) {
                result = true;
                break;
            }
        }

        return result;
    }

    /**
     * Get the floor IDs that this KillZone is spread across.
     * @returns {[]}
     */
    getFloorIds() {
        let result = [];

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup();

        $.each(this.enemies, function (i, id) {
            /** @type Enemy */
            let enemy = enemyMapObjectGroup.findMapObjectById(id);

            if (enemy !== null && !result.includes(enemy.floor_id)) {
                result.push(enemy.floor_id);
            }
        });

        return result;
    }

    /**
     * Get the enemy forces that will be added if this enemy pack is killed.
     */
    getEnemyForces() {
        let result = 0;

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup();
        for (let i = 0; i < this.enemies.length; i++) {
            /** @type {Enemy} */
            let enemy = enemyMapObjectGroup.findMapObjectById(this.enemies[i]);
            if (enemy !== null) {
                result += enemy.getEnemyForces();
            }
        }

        return result;
    }

    /**
     * Get the amount of shrouded stacks that you will have after this pack has been killed.
     * @returns {number}
     */
    getShroudedEnemyStacksCumulative() {
        // You always get one bonus for some reason
        let result = 1;

        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup();
        for (let key in killZoneMapObjectGroup.objects) {
            let killZone = killZoneMapObjectGroup.objects[key];
            if (killZone.getIndex() <= this.getIndex()) {
                result += killZone.getShroudedEnemyStacks();
            }
        }

        return result;
    }

    /**
     * Get the amount of enemy forces that will be killed after this pack has been killed.
     * @returns {number}
     */
    getEnemyForcesCumulative() {
        let result = 0;

        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup();
        for (let key in killZoneMapObjectGroup.objects) {
            let killZone = killZoneMapObjectGroup.objects[key];
            if (killZone.getIndex() <= this.getIndex()) {
                result += killZone.getEnemyForces();
            }
        }

        return result;
    }

    /**
     *
     * @param {Array} spellIds
     */
    setSpells(spellIds) {
        this.spellIds = [];
        this.spells = [];

        let mapContext = getState().getMapContext();
        for (let i = 0; i < spellIds.length; i++) {
            let spellId = parseInt(spellIds[i]);

            this.spellIds.push(spellId);
            this.spells.push(mapContext.findSpellById(spellId));
        }

        this.signal(KillZone.SIGNALS.KILLZONE_SPELLSCHANGED);
    }

    /**
     * Bulk sets the enemies for this killzone.
     * @param enemies
     */
    setEnemies(enemies) {
        console.assert(this instanceof KillZone, 'this is not a KillZone', this);

        // .sort() adjusts the array in place, but we don't care for the order
        if (_.isEqual(this.enemies.sort(), enemies.sort())) {
            console.log(`Not executing set enemies - the current and received list of enemies is the same`, this.enemies, enemies);
            return;
        }

        let self = this;

        let previousForces = this.getEnemyForces();

        // Remove any enemies that we may have had
        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup();

        this._isBulkUpdating = true;

        // Copy enemies array as we're making changes in it by removing enemies
        let currentEnemies = [...this.enemies];
        for (let i = 0; i < currentEnemies.length; i++) {
            let enemyId = currentEnemies[i];
            /** @type Enemy */
            let enemy = enemyMapObjectGroup.findMapObjectById(enemyId);
            if (enemy !== null) {
                self._removeEnemy(enemy);
            } else {
                console.warn('Remove: unable to find enemy with id ' + enemyId + ' for KZ ' + self.id + ' on floor ' + self.floor_id + ', ' +
                    'this enemy was probably removed during a migration?');
            }
        }

        for (let i = 0; i < enemies.length; i++) {
            let enemyId = enemies[i];
            /** @type Enemy */
            let enemy = enemyMapObjectGroup.findMapObjectById(enemyId);
            if (enemy !== null) {
                if (!enemy.shouldBeIgnored()) {
                    self._addEnemy(enemy);
                } else {
                    console.log(`Not adding enemy ${enemy.id} to killzone ${this.id}, enemy should be ignored!`);
                }
            } else {
                console.warn('Add: unable to find enemy with id ' + enemyId + ' for KZ ' + self.id + ' on floor ' + self.floor_id + ', ' +
                    'this enemy was probably removed during a migration?');
            }
        }

        this._isBulkUpdating = false;

        let newForces = this.getEnemyForces();
        this.signal(KillZone.SIGNALS.KILLZONE_ENEMIESCHANGED, {previousForces: previousForces, newForces: newForces});

        this.redrawConnectionsToEnemies();
    }

    /**
     * Removes any existing UI connections to enemies.
     */
    removeExistingConnectionsToEnemies() {
        console.assert(this instanceof KillZone, 'this is not a KillZone', this);

        this.visual.remove();
    }

    /**
     * Throws away all current visible connections to enemies, and rebuilds the visuals.
     */
    redrawConnectionsToEnemies() {
        console.assert(this instanceof KillZone, 'this is not a KillZone', this);

        // Subclasses remove what they draw along with the outline here
        this.removeExistingConnectionsToEnemies();

        this.visual.redraw();
    }

    /**
     * Get a latlng object describing the centeroid of the enemies layer.
     * @returns {L.latLng}
     */
    getLayerCenteroid() {
        return getCenteroid(this._getVisibleEntitiesLatLngs(this.enemies));
    }

    /**
     * The index of this KillZone.
     * @returns {number}
     */
    getIndex() {
        return this.index;
    }

    /**
     * Sets the index of this pull.
     * @param index
     */
    setIndex(index) {
        this.index = index;

        // this.bindTooltip();
    }

    /**
     *
     * @returns {boolean}
     */
    isVisible() {
        // Visible is not tied to having a layer here; we are visible if we're on the same floor
        return this._getVisibleEntitiesLatLngs(this.enemies).length > 0;
    }

    /**
     * Get the amount of shrouded stacks in this pull
     */
    getShroudedEnemyStacks() {
        let result = 0;

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup();
        for (let i = 0; i < this.enemies.length; i++) {
            let enemyId = this.enemies[i];
            /** @type {Enemy} */
            let enemy = enemyMapObjectGroup.findMapObjectById(enemyId);
            if (enemy.isShrouded()) {
                result += 1;
            } else if (enemy.isShroudedZulGamux()) {
                result += 3;
            }
        }

        return result;
    }

    /**
     *
     * @returns {boolean}
     */
    isVisibleOnScreen() {
        let result = false;
        if (this.isVisible() && this.visual.enemiesLayer !== null) {
            result = this.map.leafletMap.getBounds().contains(this.getLayerCenteroid())
        }
        return result;
    }

    bindTooltip() {
        super.bindTooltip();

        this.visual.bindTooltip();
    }

    // To be overridden by any implementing classes
    onLayerInit() {
        console.assert(this instanceof KillZone, 'this is not a KillZone', this);
        console.assert(this.layer instanceof L.Layer, 'this.layer is not an L.Layer', this);
        super.onLayerInit();

        let self = this;

        // When we're moved, keep drawing the connections anew
        this.layer.on('move', function () {
            self.redrawConnectionsToEnemies();
        });


        // When we have all data, redraw the connections. Not sooner or otherwise we may not have the enemies back yet
        this.map.register(DungeonMap.SIGNALS.MAP_MAPOBJECTGROUPSLOADED, this, function () {
            // Hide the killzone layer when in preview mode
            if (self.map.options.noUI) {
                let killZoneMapObjectGroup = self.map.mapObjectGroupManager.getKillZoneMapObjectGroup();
                killZoneMapObjectGroup.setMapObjectVisibility(self, false);
            }
        });

        this.register(MapObject.SIGNALS.OBJECT_DELETED, this, function () {
            let enemyMapObjectGroup = self.map.mapObjectGroupManager.getEnemyMapObjectGroup();
            $.each(self.enemies, function (i, id) {
                let enemy = enemyMapObjectGroup.findMapObjectById(id);
                if (enemy !== null) {
                    // Detach ourselves
                    enemy.setKillZone(null);
                } else {
                    // Also triggered when multiple floors and the enemies we're attached to are not loaded
                    // console.warn('Unable to find enemy with id ' + id + ' for KZ ' + self.id + ' on floor ' + self.floor_id + ', ' +
                    //     'this enemy was probably removed during a migration?');
                }
            });
        });

        // When we're synced, construct the popup.  We don't know the ID before that so we cannot properly bind the popup.
        this.register(MapObject.SIGNALS.OBJECT_CHANGED, this, function (event) {
            // Restore the connections to our enemies
            self.redrawConnectionsToEnemies();
        });
    }

    localDelete(massDelete = false) {
        // Detach from all enemies upon deletion
        this._detachFromEnemies();

        super.localDelete(massDelete);
    }

    /**
     * @inheritDoc
     */
    onSaveSuccess(json, massSave = false) {
        super.onSaveSuccess(json);

        this.redrawConnectionsToEnemies();

        this.signal(KillZone.SIGNALS.KILLZONE_CHANGED, {enemy_forces: json.enemy_forces, mass_save: massSave});
    }

    /**
     * @inheritDoc
     **/
    onDeleteSuccess(json, massDelete = false) {
        super.onDeleteSuccess(json);

        this.signal(KillZone.SIGNALS.KILLZONE_CHANGED, {enemy_forces: json.enemy_forces, mass_delete: massDelete});
    }

    cleanup() {
        let self = this;
        let state = getState();


        state.getMapContext().unregister(MapContext.SIGNALS.TEEMING_CHANGED, this);
        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup();
        if (killZoneMapObjectGroup) {
            killZoneMapObjectGroup.unregister(KillZoneMapObjectGroup.SIGNALS.KILLZONE_CHANGED, this);
        }
        state.unregister(StateManager.SIGNALS.MAPZOOMLEVEL_CHANGED, this);
        state.unregister(StateManager.SIGNALS.KILLZONESNUMBERSTYLE_CHANGED, this);
        this.unregister(MapObject.SIGNALS.OBJECT_DELETED, this);
        this.unregister(MapObject.SIGNALS.OBJECT_CHANGED, this);
        this.map.unregister(DungeonMap.SIGNALS.MAP_REFRESH, this);
        this.map.unregister(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this);
        this.map.unregister(DungeonMap.SIGNALS.MAP_MAPOBJECTGROUPSLOADED, this);

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup();
        $.each(enemyMapObjectGroup.objects, function (i, enemy) {
            // enemy.setSelectable(false);
            enemy.unregister(Enemy.SIGNALS.ENEMY_SELECTED, self);
            enemy.unregister(Enemy.SIGNALS.KILLZONE_DETACHED, self);
        });

        this.removeExistingConnectionsToEnemies();

        super.cleanup();
    }

    toString() {
        return `Pull ${this.index}`;
    }
}
