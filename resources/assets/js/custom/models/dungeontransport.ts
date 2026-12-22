import {c} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.js';
import {DungeonTransportVisual} from '../iconvisuals/dungeontransportvisual.ts';
import {LeafletIconUnknown} from '../iconvisuals/iconvisual.ts';
import {MapContextMappingVersionEdit} from '../mapcontext/mapcontextmappingversionedit.ts';
import {MapObjectGroup} from '../mapobjectgroups/mapobjectgroup.ts';
import {StateManager} from '../statemanager.ts';
import {Attribute} from './attribute.ts';
import {Icon} from './icon.ts';
import {MapObject} from './mapobject.ts';
import type {Floor} from '../../types/mapping.d.ts';

export type PathVertex = {lat: number, lng: number, floor_id: number};

export const DUNGEON_TRANSPORT_DEFAULT_MAP_ICON_TYPE_KEY = 'portal_blue';

L.Draw.DungeonTransport = L.Draw.Marker.extend({
    statics: {
        TYPE: 'dungeontransport'
    },
    options: {
        icon: LeafletIconUnknown
    },
    initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: Record<string, any>) {
        // Save the type so super can fire, need to do this as cannot do this.TYPE :(
        this.type = L.Draw.DungeonTransport.TYPE;
        L.Draw.Feature.prototype.initialize.call(this, map, options);
    }
});

L.Draw.DungeonTransportPath = L.Draw.Polyline.extend({
    statics: {
        TYPE: 'dungeontransportpath'
    },
    initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: Record<string, any>) {
        L.Draw.Polyline.prototype.initialize.call(this, map, options);
        this.type = L.Draw.DungeonTransportPath.TYPE;
    },
    /**
     * Hands the drawn vertices to options.onCreated instead of firing draw:created, which would add the line to the
     * map as a new map object.
     */
    _fireCreatedEvent: function (this: any) {
        this.options.onCreated(this._poly.getLatLngs());
    }
});

/**
 * One end of a portal, boat, shortcut or other transport. Clicking it takes the viewer to its linked partner.
 *
 * @property {Number|null} linked_dungeon_transport_id
 * @property {Number|null} target_dungeon_id
 * @property {String|null} link_key
 * @property {String|null} path_vertices_json [{lat, lng, floor_id}], from this transport towards its partner
 * @property {String|null} facade_path_vertices_json The same path on the facade, when the map shows the facade floor next
 *                                                   to the floors the path is stored on
 */
export class DungeonTransport extends Icon {
    declare visual: DungeonTransportVisual;
    declare linked_dungeon_transport_id: number | null;
    declare target_dungeon_id: number | null;
    declare link_key: string | null;
    declare path_vertices_json: string | null;
    declare facade_path_vertices_json: string | null;
    declare mouseOver: boolean;

    constructor(map: DungeonMap, layer: L.Marker | null) {
        super(map, layer, {name: 'dungeontransport', has_route_model_binding: true});

        this.label = 'DungeonTransport';
        this.mouseOver = false;
        this.setMapIconType(getState().getMapContext().getMapIconTypeByKey(DUNGEON_TRANSPORT_DEFAULT_MAP_ICON_TYPE_KEY), false);

        // Either end of a pair may finish loading or be shown last, and only one of them draws the line between them
        this.register([MapObject.SIGNALS.OBJECT_INITIALIZED, MapObject.SIGNALS.OBJECT_CHANGED, MapObject.SIGNALS.SHOWN, MapObject.SIGNALS.HIDDEN], this, this._rebuildPairLines.bind(this));
        this.register(MapObject.SIGNALS.OBJECT_DELETED, this, this._onDeleted.bind(this));
        this._getMapObjectGroup().register(MapObjectGroup.SIGNALS.VISIBILITY_CHANGED, this, this._rebuildPathLayer.bind(this));
    }

    /**
     * @inheritDoc
     */
    _onFloorIdChanged(floorIdChangedEvent: unknown): void {
        super._onFloorIdChanged(floorIdChangedEvent);

        this._rebuildPathLayer();
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force: boolean = false): Attribute[] {
        console.assert(this instanceof DungeonTransport, 'this was not a DungeonTransport', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        let attributes = super._getAttributes(force);
        let factionAttribute = attributes.find(attribute => attribute.name === 'faction')!;
        factionAttribute.values = (factionAttribute.values as {id: string, name: string}[]).map(faction => faction.id === 'any' ?
            {id: faction.id, name: lang.get('js.dungeontransport_faction_any_option')} : faction);

        return this._cachedAttributes = attributes.concat([
            new Attribute({
                name: 'linked_dungeon_transport_id',
                type: 'select',
                values: this._getLinkedDungeonTransportSelectValues.bind(this),
                live_search: true,
                default: null,
            }),
            new Attribute({
                name: 'target_dungeon_id',
                type: 'select',
                values: () => (getState().getMapContext() as MapContextMappingVersionEdit).getDungeonSelectValues(false),
                live_search: true,
                default: null,
            }),
            new Attribute({
                name: 'link_key',
                type: 'text',
                default: null,
            }),
            new Attribute({
                name: 'path_vertices_json',
                type: 'text',
                edit: false,
                default: null,
            }),
            new Attribute({
                name: 'facade_path_vertices_json',
                type: 'text',
                edit: false,
                save: false,
                default: null,
            }),
        ]);
    }

    _getLinkedDungeonTransportSelectValues(): {id: number, name: string}[] {
        let mapContext = getState().getMapContext();

        return (Object.values(this._getMapObjectGroup().objects) as DungeonTransport[])
            .filter(dungeonTransport => dungeonTransport.id !== this.id && dungeonTransport.id > 0)
            .map(dungeonTransport => {
                let floor = mapContext.getFloorById(dungeonTransport.floor_id) as Floor | false;

                return {
                    id: dungeonTransport.id,
                    name: lang.get('js.dungeontransport_linked_dungeon_transport_id_option', {
                        id: dungeonTransport.id as unknown as string,
                        text: lang.get(dungeonTransport.getName()),
                        floor: floor === false ? '?' : lang.get(floor.name as string),
                    }),
                };
            });
    }

    _getMapObjectGroup(): DungeonTransportMapObjectGroup {
        return this.map.mapObjectGroupManager.getDungeonTransportMapObjectGroup()!;
    }

    getLinkedDungeonTransport(): DungeonTransport | null {
        if (this.linked_dungeon_transport_id === null || this.linked_dungeon_transport_id <= 0) {
            return null;
        }

        let linkedDungeonTransport = this._getMapObjectGroup().findMapObjectById(this.linked_dungeon_transport_id) as DungeonTransport | null;

        return linkedDungeonTransport === null || linkedDungeonTransport._deleted ? null : linkedDungeonTransport;
    }

    /**
     * Of a two-way pair only one end draws the line between them.
     */
    isTwoWayWith(linkedDungeonTransport: DungeonTransport): boolean {
        return linkedDungeonTransport.linked_dungeon_transport_id === this.id;
    }

    /**
     * Of a two-way pair only the lower id draws the line between them.
     */
    isPairLineOwner(linkedDungeonTransport: DungeonTransport): boolean {
        return !this.isTwoWayWith(linkedDungeonTransport) || this.id < linkedDungeonTransport.id;
    }

    /**
     * @param onFacade The path as it runs on the facade, where the map holds that next to the stored path.
     */
    getPathVertices(onFacade: boolean = false): PathVertex[] {
        let pathVerticesJson = onFacade && this.facade_path_vertices_json ? this.facade_path_vertices_json : this.path_vertices_json;

        return pathVerticesJson ? JSON.parse(pathVerticesJson) : [];
    }

    /**
     * Either end of a two-way pair may hold the pair's path.
     *
     * @param onFacade The path as it runs on the facade, where the map holds that next to the stored path.
     * @returns The pair's path, running from this transport to its partner.
     */
    getPairPathVertices(onFacade: boolean = false): PathVertex[] {
        let pathVertices = this.getPathVertices(onFacade);
        let linkedDungeonTransport = this.getLinkedDungeonTransport();

        if (pathVertices.length === 0 && linkedDungeonTransport !== null && this.isTwoWayWith(linkedDungeonTransport)) {
            return linkedDungeonTransport.getPathVertices(onFacade).reverse();
        }

        return pathVertices;
    }

    /**
     * On the facade, a vertex on a floor the facade does not hold keeps that floor's coordinates and is left out too.
     *
     * @returns Each run of the pair's consecutive vertices on the floor.
     */
    getPathLatLngRuns(floor: {id: number, facade?: boolean | number}): L.LatLngTuple[][] {
        let runs: L.LatLngTuple[][] = [];
        let run: L.LatLngTuple[] = [];

        for (let vertex of this.getPairPathVertices(!!floor.facade)) {
            if (vertex.floor_id === floor.id) {
                run.push([vertex.lat, vertex.lng]);
            } else {
                runs.push(run);
                run = [];
            }
        }
        runs.push(run);

        return runs.filter(latLngs => latLngs.length >= 2);
    }

    _rebuildPairLines(): void {
        let linkedDungeonTransport = this.getLinkedDungeonTransport();
        if (linkedDungeonTransport !== null) {
            if (linkedDungeonTransport.isVisible()) {
                linkedDungeonTransport._rebuildDecorator();
            }
            linkedDungeonTransport._rebuildPathLayer();
        }

        if (this.isVisible()) {
            this._rebuildDecorator();
        }
        this._rebuildPathLayer();
    }

    /**
     * @returns The line's options, coloured by the transport's faction.
     */
    getConnectionPolylineOptions(): L.PolylineOptions {
        let factionColors: Record<string, string> = c.map.dungeontransport.factionColors;

        return $.extend({}, c.map.dungeontransport.connectionPolylineOptions, {
            color: factionColors[this.faction] ?? factionColors.any,
        });
    }

    _getConnectionPolylineOptions(linkedDungeonTransport: DungeonTransport | null): L.PolylineOptions {
        let options = this.getConnectionPolylineOptions();
        if (this.mouseOver || linkedDungeonTransport?.mouseOver) {
            options = $.extend({}, options, c.map.dungeontransport.connectionPolylineMouseoverOptions);
        }

        return options;
    }

    /**
     * @returns True when the line to the linked transport only goes one way, so it gets an arrowhead
     */
    _isOneWayWith(linkedDungeonTransport: DungeonTransport | null): boolean {
        return linkedDungeonTransport !== null && !this.isTwoWayWith(linkedDungeonTransport);
    }

    /**
     * @param runs Lists of points, each drawn as its own line
     */
    _createConnectionGroup(runs: L.LatLngExpression[][], linkedDungeonTransport: DungeonTransport | null): L.FeatureGroup {
        return this.visual.createConnectionGroup(
            runs,
            this._getConnectionPolylineOptions(linkedDungeonTransport),
            this._isOneWayWith(linkedDungeonTransport),
        );
    }

    /**
     * @inheritDoc
     */
    _getDecorator(): L.Layer | null {
        let linkedDungeonTransport = this.getLinkedDungeonTransport();

        if (this.layer === null || linkedDungeonTransport === null || linkedDungeonTransport.layer === null ||
            !this.isVisible() || !linkedDungeonTransport.isVisible() || !this.isPairLineOwner(linkedDungeonTransport) ||
            this.getPairPathVertices().length > 0) {
            return null;
        }

        return this._createConnectionGroup(
            [[this.layer.getLatLng(), (linkedDungeonTransport.layer as L.Marker).getLatLng()]],
            linkedDungeonTransport,
        );
    }

    /**
     * A transport not linked to another one on this map, such as one linked to another dungeon by its link key, draws
     * its own path. One linked to a transport that is gone draws nothing.
     *
     * @returns The pair's path on the current floor, when this transport draws the pair's line.
     */
    _getPathLayer(): L.FeatureGroup | null {
        let linkedDungeonTransport = this.getLinkedDungeonTransport();
        let drawsThePath = linkedDungeonTransport === null ?
            !((this.linked_dungeon_transport_id as number) > 0) : this.isPairLineOwner(linkedDungeonTransport);

        if (!drawsThePath || !this._getMapObjectGroup().isShown() || !this.isForCurrentFaction()) {
            return null;
        }

        let runs = this.getPathLatLngRuns(getState().getCurrentFloor() as Floor);
        if (runs.length === 0) {
            return null;
        }

        return this._createConnectionGroup(runs, linkedDungeonTransport);
    }

    /**
     * The path is drawn on floors this transport is not on, where shouldBeVisible() is false anyway, so it repeats the
     * faction filter itself.
     */
    isForCurrentFaction(): boolean {
        let faction = getState().getMapContext().getFaction();

        return this.faction === 'any' || faction === 'any' || this.faction === faction;
    }

    _rebuildPathLayer(): void {
        this._cleanPathLayer();

        this.visual.setPathLayer(this._getPathLayer());
    }

    /**
     * The transports that drew their line to this one have nothing left to draw it to.
     */
    _onDeleted(): void {
        this._cleanPathLayer();

        (Object.values(this._getMapObjectGroup().objects) as DungeonTransport[])
            .filter(dungeonTransport => dungeonTransport !== this && dungeonTransport.linked_dungeon_transport_id === this.id)
            .forEach(dungeonTransport => dungeonTransport._rebuildPairLines());
    }

    _cleanPathLayer(): void {
        this.visual.setPathLayer(null);
    }

    /**
     * Where clicking this transport leads in another dungeon, or null when it leads nowhere (or this map does not navigate).
     */
    getNavigation(): {dungeonName: string, floorName?: string | null, url: string} | null {
        console.assert(this instanceof DungeonTransport, 'this is not a DungeonTransport', this);

        return getState().getMapContext().getDungeonTransportNavigation(this.id);
    }

    /**
     * Takes the viewer to the linked transport: pans to it when it is on the floor being viewed, switches floors otherwise.
     * Without a linked transport it opens the dungeon the transport leads to, if any.
     */
    travel(): void {
        let linkedDungeonTransport = this.getLinkedDungeonTransport();
        if (linkedDungeonTransport === null) {
            let navigation = this.getNavigation();
            if (navigation !== null) {
                window.location.href = navigation.url;
            }

            return;
        }

        if (linkedDungeonTransport.layer === null) {
            return;
        }

        let state = getState();
        let latLng = (linkedDungeonTransport.layer as L.Marker).getLatLng();

        if (linkedDungeonTransport.floor_id === (state.getCurrentFloor() as Floor).id) {
            this.map.leafletMap.panTo(latLng);
        } else {
            state.setFloorId(linkedDungeonTransport.floor_id as number, [latLng.lat, latLng.lng]);
        }
    }

    /**
     * @inheritDoc
     */
    onLayerInit(): void {
        console.assert(this instanceof DungeonTransport, 'this is not a DungeonTransport', this);
        super.onLayerInit();

        this.visual.bindInteractions();
    }

    setMouseOver(mouseOver: boolean): void {
        this.mouseOver = mouseOver;
        this._rebuildPairLines();
    }

    /**
     * @inheritDoc
     */
    _createVisual(map: DungeonMap): DungeonTransportVisual {
        return new DungeonTransportVisual(map, this);
    }

    /**
     * @returns The comment, or the icon's name when there is no comment.
     */
    getName(): string {
        return super.getDisplayText();
    }

    /**
     * @inheritDoc
     */
    getDisplayText(): string {
        console.assert(this instanceof DungeonTransport, 'this is not a DungeonTransport', this);

        let text = this.getName();
        let linkedDungeonTransport = this.getLinkedDungeonTransport();
        let state = getState();

        if (linkedDungeonTransport !== null && linkedDungeonTransport.floor_id !== this.floor_id) {
            let floor = state.getMapContext().getFloorById(linkedDungeonTransport.floor_id as number) as Floor | false;

            if (floor !== false) {
                return lang.get('js.dungeontransport_to_floor_label', {text: lang.get(text), floor: lang.get(floor.name as string)});
            }
        }

        if (linkedDungeonTransport === null) {
            let navigation = this.getNavigation();
            if (navigation !== null && navigation.floorName) {
                return lang.get('js.dungeontransport_to_dungeon_floor_label', {
                    text: lang.get(text),
                    floor: lang.get(navigation.floorName),
                    dungeon: lang.get(navigation.dungeonName),
                });
            }

            if (navigation !== null) {
                return lang.get('js.dungeontransport_go_to_dungeon_label', {dungeon: lang.get(navigation.dungeonName)});
            }
        }

        return text;
    }

    /**
     * @inheritDoc
     */
    isEditable(): boolean {
        return getState().getMapContext() instanceof MapContextMappingVersionEdit;
    }

    toString(): string {
        return `Transport (${this.comment === null ? '' : this.comment.substring(0, 25)})`;
    }

    /**
     * @inheritDoc
     */
    cleanup(): void {
        super.cleanup();

        this._cleanPathLayer();
        this.unregister([MapObject.SIGNALS.OBJECT_INITIALIZED, MapObject.SIGNALS.OBJECT_CHANGED, MapObject.SIGNALS.SHOWN, MapObject.SIGNALS.HIDDEN, MapObject.SIGNALS.OBJECT_DELETED], this);
        getState().unregister(StateManager.SIGNALS.FLOORID_CHANGED, this);
        this._getMapObjectGroup().unregister(MapObjectGroup.SIGNALS.VISIBILITY_CHANGED, this);
    }
}
