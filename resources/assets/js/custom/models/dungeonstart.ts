import {DungeonMap} from '../dungeonmap.js';
import {DungeonStartVisual, LeafletDungeonStartIcon} from '../iconvisuals/dungeonstartvisual.ts';
import {MapContextMappingVersionEdit} from '../mapcontext/mapcontextmappingversionedit.js';
import {StateManager} from '../statemanager.ts';
import {Attribute} from './attribute.ts';
import {MapObject} from './mapobject.ts';
import {VersionableMapObject} from './versionablemapobject.ts';
import type {Floor} from '../../types/mapping.d.ts';

L.Draw.DungeonStart = L.Draw.Marker.extend({
    statics: {
        TYPE: 'dungeonstart'
    },
    options: {
        icon: LeafletDungeonStartIcon
    },
    initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: Record<string, any>) {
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
    declare visual: DungeonStartVisual;
    declare layer: L.Marker | null;
    declare floor_id: number;
    declare target_dungeon_id: number | null;
    declare comment: string | null;
    declare raid: boolean;
    declare min_suggested_level: number | null;
    declare max_suggested_level: number | null;

    constructor(map: DungeonMap, layer: L.Marker | null) {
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
    _getAttributes(force: boolean = false): Attribute[] {
        console.assert(this instanceof DungeonStart, 'this was not a DungeonStart', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        return this._cachedAttributes = super._getAttributes(force).concat([
            new Attribute({
                name: 'floor_id',
                type: 'int',
                edit: false, // Not directly changeable by user
                default: (getState().getCurrentFloor() as Floor).id,
            }),
            new Attribute({
                name: 'target_dungeon_id',
                type: 'select',
                values: () => (getState().getMapContext() as MapContextMappingVersionEdit).getDungeonSelectValues(false),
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
                getter: () => this.layer!.getLatLng().lat,
            }),
            new Attribute({
                name: 'lng',
                type: 'float',
                edit: false,
                getter: () => this.layer!.getLatLng().lng,
            }),
        ]);
    }

    /**
     * @private
     */
    _refreshVisual(): void {
        console.assert(this instanceof DungeonStart, 'this was not a DungeonStart', this);

        this.visual.refresh();
    }

    /**
     * @returns {L.Marker|null}
     */
    getVisualLayer(): L.Marker | null {
        return this.layer;
    }

    /**
     * @returns {String} The map icon image this start shows
     */
    getVisualIconKey(): string {
        return this.raid ? 'raid_start' : 'dungeon_start';
    }

    /**
     * @returns {String}
     */
    getDisplayText(): string {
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
    getSuggestedLevelText(): string | null {
        console.assert(this instanceof DungeonStart, 'this was not a DungeonStart', this);

        let navigation = this.getNavigation();
        if (navigation !== null && navigation.backLink) {
            return null;
        }

        let min = this.min_suggested_level ?? null;
        let max = this.max_suggested_level ?? null;

        if (min !== null && max !== null) {
            return min === max ?
                lang.get('js.dungeonstart_suggested_level', {level: min as unknown as string}) :
                lang.get('js.dungeonstart_suggested_level_range', {min: min as unknown as string, max: max as unknown as string});
        } else if (min !== null) {
            return lang.get('js.dungeonstart_suggested_level_min', {min: min as unknown as string});
        } else if (max !== null) {
            return lang.get('js.dungeonstart_suggested_level_max', {max: max as unknown as string});
        }

        return null;
    }

    /**
     * Where clicking this start leads, or null when it leads nowhere.
     *
     * @returns {{backLink: Boolean, dungeonName: String, url: String}|null}
     */
    getNavigation(): {backLink: boolean, dungeonName: string, url: string} | null {
        console.assert(this instanceof DungeonStart, 'this was not a DungeonStart', this);

        return getState().getMapContext().getDungeonStartNavigation(this.id);
    }

    /**
     * @inheritDoc
     */
    onLayerInit(): void {
        console.assert(this instanceof DungeonStart, 'this was not a DungeonStart', this);
        super.onLayerInit();

        this.visual.bindInteractions();

        this._refreshVisual();
    }

    /**
     * Opens the dungeon this start leads to, if any.
     */
    navigate(): void {
        let navigation = this.getNavigation();
        if (navigation !== null) {
            window.location.href = navigation.url;
        }
    }

    /**
     * @inheritDoc
     */
    bindTooltip(): void {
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
    isEditable(): boolean {
        return getState().getMapContext() instanceof MapContextMappingVersionEdit;
    }

    /**
     * @inheritDoc
     */
    isDeletable(): boolean {
        return this.isEditable();
    }

    toString(): string {
        return `Dungeon start ${this.comment === null ? '' : `(${this.comment.substring(0, 50)})`}`;
    }

    /**
     * @inheritDoc
     */
    cleanup(): void {
        console.assert(this instanceof DungeonStart, 'this was not a DungeonStart', this);
        super.cleanup();

        this.unregister(MapObject.SIGNALS.OBJECT_CHANGED, this);
        this.map.unregister(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this);
        getState().unregister(StateManager.SIGNALS.MAPZOOMLEVEL_CHANGED, this);
    }
}
