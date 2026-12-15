// @ts-nocheck
import {DungeonMap} from '../dungeonmap.js';
import {DungeonStartVisual, LeafletDungeonStartIcon} from '../iconvisuals/dungeonstartvisual.js';
import {MapContextMappingVersionEdit} from '../mapcontext/mapcontextmappingversionedit.js';
import {StateManager} from '../statemanager.js';
import {Attribute} from './attribute.js';
import {MapObject} from './mapobject.js';
import {VersionableMapObject} from './versionablemapobject.js';

L.Draw.DungeonStart = L.Draw.Marker.extend({
    statics: {
        TYPE: 'dungeonstart'
    },
    options: {
        icon: LeafletDungeonStartIcon
    },
    initialize: function (map, options) {
        // Save the type so super can fire, need to do this as cannot do this.TYPE :(
        this.type = L.Draw.DungeonStart.TYPE;
        L.Draw.Feature.prototype.initialize.call(this, map, options);
    }
});

/**
 * Where the party enters the dungeon.
 *
 * @property {Number} floor_id
 * @property {Number|null} target_dungeon_id
 * @property {String|null} comment
 * @property {Boolean} raid
 * @property {Number|null} min_suggested_level
 * @property {Number|null} max_suggested_level
 * @property {Number} lat
 * @property {Number} lng
 */
export class DungeonStart extends VersionableMapObject {
    constructor(map, layer) {
        super(map, layer, {name: 'dungeonstart', has_route_model_binding: true});

        this.label = 'DungeonStart';

        /** @type {DungeonStartVisual} */
        this.visual = new DungeonStartVisual(map, this);

        this.register(MapObject.SIGNALS.OBJECT_CHANGED, this, this._refreshVisual.bind(this));
        this.map.register(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this, this._refreshVisual.bind(this));
        getState().register(StateManager.SIGNALS.MAPZOOMLEVEL_CHANGED, this, this._refreshVisual.bind(this));
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force = false) {
        console.assert(this instanceof DungeonStart, 'this was not a DungeonStart', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        return this._cachedAttributes = super._getAttributes(force).concat([
            new Attribute({
                name: 'floor_id',
                type: 'int',
                edit: false, // Not directly changeable by user
                default: getState().getCurrentFloor().id,
            }),
            new Attribute({
                name: 'target_dungeon_id',
                type: 'select',
                values: () => getState().getMapContext().getDungeonSelectValues(false),
                live_search: true,
                default: null,
            }),
            new Attribute({
                name: 'comment',
                type: 'textarea',
                default: '',
            }),
            new Attribute({
                name: 'raid',
                type: 'bool',
                edit: false,
                save: false,
                default: false,
            }),
            new Attribute({
                name: 'min_suggested_level',
                type: 'int',
                edit: false,
                save: false,
                default: null,
            }),
            new Attribute({
                name: 'max_suggested_level',
                type: 'int',
                edit: false,
                save: false,
                default: null,
            }),
            new Attribute({
                name: 'lat',
                type: 'float',
                edit: false,
                getter: () => this.layer.getLatLng().lat,
            }),
            new Attribute({
                name: 'lng',
                type: 'float',
                edit: false,
                getter: () => this.layer.getLatLng().lng,
            }),
        ]);
    }

    /**
     * @private
     */
    _refreshVisual() {
        console.assert(this instanceof DungeonStart, 'this was not a DungeonStart', this);

        this.visual.refresh();
    }

    /**
     * @returns {L.Marker|null}
     */
    getVisualLayer() {
        return this.layer;
    }

    /**
     * @returns {String} The map icon image this start shows
     */
    getVisualIconKey() {
        return this.raid ? 'raid_start' : 'dungeon_start';
    }

    /**
     * @returns {String}
     */
    getDisplayText() {
        console.assert(this instanceof DungeonStart, 'this was not a DungeonStart', this);

        let navigation = this.getNavigation();
        if (navigation !== null) {
            return lang.get(
                navigation.backLink ? 'js.dungeonstart_back_to_label' : 'js.dungeonstart_go_to_label',
                {dungeon: lang.get(navigation.dungeonName)},
            );
        }

        return this.comment !== null && this.comment.length > 0 ?
            lang.get(this.comment) :
            lang.get(this.raid ? 'js.dungeonstart_raid_tooltip' : 'js.dungeonstart_tooltip');
    }

    /**
     * The suggested level range of the dungeon this start leads into, or null when it has none or leads back out.
     *
     * @returns {String|null}
     */
    getSuggestedLevelText() {
        console.assert(this instanceof DungeonStart, 'this was not a DungeonStart', this);

        let navigation = this.getNavigation();
        if (navigation !== null && navigation.backLink) {
            return null;
        }

        let min = this.min_suggested_level ?? null;
        let max = this.max_suggested_level ?? null;

        if (min !== null && max !== null) {
            return min === max ?
                lang.get('js.dungeonstart_suggested_level', {level: min}) :
                lang.get('js.dungeonstart_suggested_level_range', {min: min, max: max});
        } else if (min !== null) {
            return lang.get('js.dungeonstart_suggested_level_min', {min: min});
        } else if (max !== null) {
            return lang.get('js.dungeonstart_suggested_level_max', {max: max});
        }

        return null;
    }

    /**
     * Where clicking this start leads, or null when it leads nowhere.
     *
     * @returns {{backLink: Boolean, dungeonName: String, url: String}|null}
     */
    getNavigation() {
        console.assert(this instanceof DungeonStart, 'this was not a DungeonStart', this);

        return getState().getMapContext().getDungeonStartNavigation(this.id);
    }

    /**
     * @inheritDoc
     */
    onLayerInit() {
        console.assert(this instanceof DungeonStart, 'this was not a DungeonStart', this);
        super.onLayerInit();

        this.visual.bindInteractions();

        this._refreshVisual();
    }

    /**
     * Opens the dungeon this start leads to, if any.
     */
    navigate() {
        let navigation = this.getNavigation();
        if (navigation !== null) {
            window.location.href = navigation.url;
        }
    }

    /**
     * @inheritDoc
     */
    bindTooltip() {
        console.assert(this instanceof DungeonStart, 'this was not a DungeonStart', this);

        if (this.layer === null) {
            return;
        }

        this.unbindTooltip();

        let suggestedLevelText = this.getSuggestedLevelText();
        let tooltipText = suggestedLevelText === null ?
            this.getDisplayText() :
            lang.get('js.dungeonstart_tooltip_with_suggested_level', {text: this.getDisplayText(), level: suggestedLevelText});

        this.visual.bindTooltip(tooltipText);
    }

    /**
     * @inheritDoc
     */
    isEditable() {
        return getState().getMapContext() instanceof MapContextMappingVersionEdit;
    }

    /**
     * @inheritDoc
     */
    isDeletable() {
        return this.isEditable();
    }

    toString() {
        return `Dungeon start ${this.comment === null ? '' : `(${this.comment.substring(0, 50)})`}`;
    }

    /**
     * @inheritDoc
     */
    cleanup() {
        console.assert(this instanceof DungeonStart, 'this was not a DungeonStart', this);
        super.cleanup();

        this.unregister(MapObject.SIGNALS.OBJECT_CHANGED, this);
        this.map.unregister(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this);
        getState().unregister(StateManager.SIGNALS.MAPZOOMLEVEL_CHANGED, this);
    }
}
