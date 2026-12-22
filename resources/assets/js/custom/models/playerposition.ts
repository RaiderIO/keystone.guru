import {PlayerPositionVisual} from '../iconvisuals/playerpositionvisual.js';
import {DungeonMap} from '../dungeonmap.js';
import {StateManager} from '../statemanager.ts';
import {Attribute} from './attribute.ts';
import {MapObject} from './mapobject.ts';

export class PlayerPosition extends MapObject {
    declare player: PlayerPositionPlayer | null;
    declare visual: PlayerPositionVisual;
    declare layer: L.Marker | null;
    declare player_guid: string;
    declare character_name: string | null;
    declare lat: number;
    declare lng: number;
    declare floor_id: number;
    declare class_id: number | null;
    declare specialization_id: number | null;
    declare specialization_icon_url: string | null;

    constructor(map: DungeonMap, layer: L.Marker | null) {
        super(map, layer, {name: 'playerposition'});

        this.player = null;

        this.visual = new PlayerPositionVisual(map, this);

        this.register(MapObject.SIGNALS.OBJECT_INITIALIZED, this, this._refreshVisual.bind(this));
        getState().register(StateManager.SIGNALS.MAPZOOMLEVEL_CHANGED, this, this._refreshVisual.bind(this));
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force?: boolean): Attribute[] {
        console.assert(this instanceof PlayerPosition, 'this is not a PlayerPosition', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        return this._cachedAttributes = super._getAttributes(force).concat([
            new Attribute({
                name: 'player_guid',
                type: 'string',
                default: '',
                edit: false,
            }),
            new Attribute({
                name: 'character_name',
                type: 'string',
                default: '',
                edit: false,
            }),
            new Attribute({
                name: 'lat',
                type: 'double',
                default: 0,
                edit: false,
            }),
            new Attribute({
                name: 'lng',
                type: 'double',
                default: 0,
                edit: false,
            }),
            new Attribute({
                name: 'floor_id',
                type: 'int',
                edit: false,
            }),
            new Attribute({
                name: 'class_id',
                type: 'int',
                default: null,
                edit: false,
            }),
            new Attribute({
                name: 'specialization_id',
                type: 'int',
                default: null,
                edit: false,
            }),
            new Attribute({
                name: 'specialization_icon_url',
                type: 'string',
                default: null,
                edit: false,
            }),
        ]);
    }

    /**
     * @private
     */
    _refreshVisual(): void {
        console.assert(this instanceof PlayerPosition, 'this is not a PlayerPosition', this);

        this.visual.refresh();
    }

    /**
     * @returns {L.Marker|null}
     */
    getVisualLayer(): L.Marker | null {
        return this.layer;
    }

    /**
     */
    setPosition(lat: number, lng: number, floorId: number): void {
        console.assert(this instanceof PlayerPosition, 'this is not a PlayerPosition', this);

        this.lat = lat;
        this.lng = lng;
        this.floor_id = floorId;

        this.visual.setLatLng(lat, lng);
        this._refreshVisual();
    }

    /**
     * Applies a newly received position, smoothly gliding to it when on the same floor or jumping instantly when the
     * player changed floors.
     */
    moveTo(lat: number, lng: number, floorId: number): void {
        console.assert(this instanceof PlayerPosition, 'this is not a PlayerPosition', this);

        // Don't interpolate across floors - that would glide the marker through invalid space
        if (floorId !== this.floor_id) {
            if (this.player !== null) {
                this.player.stop();
            }

            this.setPosition(lat, lng, floorId);
            return;
        }

        if (this.player === null) {
            this.player = new PlayerPositionPlayer(this);
        }

        this.player.moveTo(lat, lng);
    }

    /**
     * Lightweight per-frame setter used by the player while interpolating. Deliberately does not refresh the visual -
     * rebuilding the icon every frame is far too heavy.
     */
    setInterpolatedPosition(lat: number, lng: number): void {
        console.assert(this instanceof PlayerPosition, 'this is not a PlayerPosition', this);

        this.lat = lat;
        this.lng = lng;

        this.visual.setLatLng(lat, lng);
    }

    setClassSpecialization(classId: number | null, specializationId: number | null, specializationIconUrl: string | null): void {
        console.assert(this instanceof PlayerPosition, 'this is not a PlayerPosition', this);

        this.class_id = classId ?? null;
        this.specialization_id = specializationId ?? null;
        this.specialization_icon_url = specializationIconUrl ?? null;

        this._refreshVisual();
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
        // Not persisted
    }

    delete(): void {
        // Not persisted
    }

    cleanup(): void {
        super.cleanup();

        if (this.player !== null) {
            this.player.stop();
        }

        getState().unregister(StateManager.SIGNALS.MAPZOOMLEVEL_CHANGED, this);
        this.unregister(MapObject.SIGNALS.OBJECT_INITIALIZED, this);
    }
}
