import {MAP_OBJECT_GROUP_USER_MOUSE_POSITION} from '../constants.ts';
import {LeafletIconUserMousePositionUnknown, UserMousePositionVisual} from '../iconvisuals/usermousepositionvisual.ts';
import {DungeonMap} from '../dungeonmap.js';
import {StateManager} from '../statemanager.ts';
import type {Floor} from '../../types/mapping.d.ts';
import {Attribute} from './attribute.ts';
import {MapObject} from './mapobject.ts';

L.Draw.UserMousePosition = L.Draw.Marker.extend({
    statics: {
        TYPE: MAP_OBJECT_GROUP_USER_MOUSE_POSITION
    },
    options: {
        icon: LeafletIconUserMousePositionUnknown
    },
    initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: Record<string, any>) {
        // Save the type so super can fire, need to do this as cannot do this.TYPE :(
        this.type = L.Draw.UserMousePosition.TYPE;
        L.Draw.Feature.prototype.initialize.call(this, map, options);
    }
});

export class UserMousePosition extends MapObject {
    declare player: UserMousePositionPlayer | null;
    declare visual: UserMousePositionVisual;
    declare layer: L.Marker | null;
    declare public_key: string;
    declare floor_id: number;
    declare initials: string;
    declare color: string;
    declare avatar_url: string | null;
    declare lat: number;
    declare lng: number;

    constructor(map: DungeonMap, layer: L.Marker | null) {
        super(map, layer, {name: 'usermouseposition'});

        this.player = null;

        this.visual = new UserMousePositionVisual(map, this);

        this.register(MapObject.SIGNALS.OBJECT_CHANGED, this, this._refreshVisual.bind(this));
        getState().register(StateManager.SIGNALS.MAPZOOMLEVEL_CHANGED, this, this._refreshVisual.bind(this));
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force?: boolean): Attribute[] {
        console.assert(this instanceof UserMousePosition, 'this is not a UserMousePosition', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        return this._cachedAttributes = super._getAttributes(force).concat([
            new Attribute({
                name: 'public_key',
                type: 'string',
                default: '',
                edit: false,
            }),
            new Attribute({
                name: 'floor_id',
                type: 'int', // Not changeable by user
                edit: false, // Not directly changeable by user
            }),
            new Attribute({
                name: 'initials',
                type: 'string',
                default: '',
                edit: false,
            }),
            new Attribute({
                name: 'color',
                type: 'string',
                default: '',
                edit: false,
            }),
            new Attribute({
                name: 'avatar_url',
                type: 'string',
                default: null,
                edit: false,
            }),
        ]);
    }

    _refreshVisual(): void {
        console.assert(this instanceof UserMousePosition, 'this is not a UserMousePosition', this);

        this.visual.refresh();
    }

    getVisualLayer(): L.Marker | null {
        return this.layer;
    }

    setPosition(lat: number, lng: number): void {
        console.assert(this instanceof UserMousePosition, 'this was not a UserMousePosition', this);
        this.lat = lat;
        this.lng = lng;

        this.visual.setLatLng(lat, lng);
    }

    onPositionsReceived(message: MousePositionMessage): void {
        console.assert(this instanceof UserMousePosition, 'this was not a UserMousePosition', this);

        // Only perform this when we're on the same floor
        if (message.floor_id === (getState().getCurrentFloor() as Floor).id) {
            // Abort any existing player - if there was any
            if (this.player !== null) {
                this.player.stop();
            }

            this.player = new UserMousePositionPlayer(this, message, this.player);
            this.player.start();
        }

        this.floor_id = message.floor_id;

        // Hide/show ourselves based on the received location
        let userMousePositionMapObjectGroup = this.map.mapObjectGroupManager.getUserMousePositionMapObjectGroup()!;
        userMousePositionMapObjectGroup.setMapObjectVisibility(this, this.shouldBeVisible());
    }

    isEditable(): boolean {
        return false;
    }

    isDeletable(): boolean {
        return false;
    }

    isEditableByPopup(): boolean {
        return false;
    }

    save(): void {
        // This map object is not savable - it does not represent anything that is in the database
    }

    delete(): void {

    }

    cleanup(): void {
        super.cleanup();

        getState().unregister(StateManager.SIGNALS.MAPZOOMLEVEL_CHANGED, this);
        this.unregister(MapObject.SIGNALS.OBJECT_CHANGED, this);
    }
}
