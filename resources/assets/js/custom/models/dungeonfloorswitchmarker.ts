import {DungeonMap} from '../dungeonmap.js';
import {EchoHandler} from '../echo/echohandler.ts';
import {DungeonFloorSwitchMarkerVisual, LeafletDungeonFloorSwitchIcon} from '../iconvisuals/dungeonfloorswitchmarkervisual.ts';
import {MapContextMappingVersionEdit} from '../mapcontext/mapcontextmappingversionedit.ts';
import {StateManager} from '../statemanager.ts';
import {Attribute} from './attribute.ts';
import {Icon} from './icon.ts';
import {MapObject} from './mapobject.ts';

L.Draw.DungeonFloorSwitchMarker = L.Draw.Marker.extend({
    statics: {
        TYPE: 'dungeonfloorswitchmarker'
    },
    options: {
        icon: LeafletDungeonFloorSwitchIcon
    },
    initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: Record<string, any>) {
        // Save the type so super can fire, need to do this as cannot do this.TYPE :(
        this.type = L.Draw.DungeonFloorSwitchMarker.TYPE;

        L.Draw.Feature.prototype.initialize.call(this, map, options);
    }
});

export class DungeonFloorSwitchMarker extends Icon {
    declare visual: DungeonFloorSwitchMarkerVisual;
    declare source_floor_id: number | null;
    declare target_floor_id: number | null;
    declare linked_dungeon_floor_switch_marker_id: number | null;
    declare floorCouplingDirection: string;
    declare direction: string | null;
    declare hidden_in_facade: boolean;
    declare mouseOver: boolean;
    declare usersOnThisFloor: string[];
    declare _refreshVisualOnShown: () => void;

    constructor(map: DungeonMap, layer: L.Marker | null) {
        super(map, layer, {name: 'dungeonfloorswitchmarker', has_route_model_binding: true});

        let self = this;

        this.mouseOver = false;

        this.label = 'DungeonFloorSwitchMarker';
        // The tooltip may be bound before target_floor_id is loaded (attributes are assigned in
        // order and map_icon_type_id's setter eagerly refreshes the visual/tooltip), which bakes
        // in the 'unknown floor' fallback text. Rebind once all attributes have loaded.
        this.register(MapObject.SIGNALS.OBJECT_INITIALIZED, this, function () {
            self.bindTooltip();

            // The two-way icon depends on the linked marker's hidden_in_facade, and either marker of a pair
            // may finish loading last
            self._refreshMapIconType();
            let linkedDungeonFloorSwitchMarker = self._getLinkedDungeonFloorSwitchMarker();
            if (linkedDungeonFloorSwitchMarker !== null) {
                linkedDungeonFloorSwitchMarker._refreshMapIconType();
            }
        });

        // Icon only redraws a visible marker, and the two-way icon is decided before the markers are shown
        this._refreshVisualOnShown = this._refreshVisual.bind(this);
        this.register(MapObject.SIGNALS.SHOWN, this, this._refreshVisualOnShown);

        if (getState().isEchoEnabled()) {
            getState().getEchoHandler().register(EchoHandler.SIGNALS.MOUSEPOSITION_RECEIVED, this, this._mousePositionReceived.bind(this));
        }

        // Whenever we have to display which users are on this floor, these users are on here
        this.usersOnThisFloor = [];
    }

    /**
     * @inheritDoc
     */
    _onFloorIdChanged(floorIdChangedEvent: unknown): void {
        super._onFloorIdChanged(floorIdChangedEvent);

        // Invalidate the cache
        this._cachedAttributes = null;
        // Rebuild the popup so that we have proper
        this._assignPopup();
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force: boolean = false): Attribute[] {
        console.assert(this instanceof DungeonFloorSwitchMarker, 'this was not an DungeonFloorSwitchMarker', this);
        let self = this;

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        // Bit of an hack to hide properties that should not be editable by the user - we set them manually based on other fields
        let superAttributes = super._getAttributes(force);
        for (let i = 0; i < superAttributes.length; i++) {
            let attribute = superAttributes[i];
            if (attribute.options.name === 'comment') {
                attribute.options.edit = false;
            } else if (attribute.options.name === 'map_icon_type_id') {
                attribute.options.edit = false;
            }
        }

        return this._cachedAttributes = superAttributes.concat([
            new Attribute({
                name: 'source_floor_id',
                type: 'select',
                values: function () {
                    // Fill it with all floors except our current floor, this is done for floor unions so selecting the current floor would make no sense
                    return getState().getMapContext().getFloorSelectValues(self.floor_id);
                },
                default: null
            }),
            new Attribute({
                name: 'target_floor_id',
                type: 'select',
                values: function () {
                    // Fill it with all floors except our current floor, we can't switch to our own floor, that'd be silly
                    return getState().getMapContext().getFloorSelectValues(self.floor_id);
                },
                default: null
            }),
            new Attribute({
                name: 'linked_dungeon_floor_switch_marker_id',
                type: 'int',
                default: -1
            }),
            new Attribute({
                name: 'floorCouplingDirection',
                type: 'string',
                edit: false,
                save: false
            }),
            new Attribute({
                name: 'direction',
                type: 'select',
                values: function () {
                    return [
                        {id: 'down', name: lang.get('mapicontypes.door_down')},
                        {id: 'left', name: lang.get('mapicontypes.door_left')},
                        {id: 'right', name: lang.get('mapicontypes.door_right')},
                        {id: 'up', name: lang.get('mapicontypes.door_up')},
                    ];
                },
                setter: function (value: string | null) {
                    self.direction = value;

                    self._refreshMapIconType();
                },
                default: null
            }),
            new Attribute({
                name: 'hidden_in_facade',
                type: 'bool',
                default: 0,
            }),
            new Attribute({
                name: 'ingameX',
                type: 'float',
                edit: false,
                save: false
            }),
            new Attribute({
                name: 'ingameY',
                type: 'float',
                edit: false,
                save: false
            })
        ]);
    }

    _mousePositionReceived(e: {data: {floor_id: number, user: {public_key: string}}}): void {
        let mousePosition = e.data;

        let changed = false;

        // If the user is on this floor..
        if (mousePosition.floor_id === this.target_floor_id) {
            // Add the user to this floor
            if (!this.usersOnThisFloor.includes(mousePosition.user.public_key)) {
                this.usersOnThisFloor.push(mousePosition.user.public_key);

                changed = true;
            }
        } else {
            // Remove it from the list
            let index = this.usersOnThisFloor.indexOf(mousePosition.user.public_key);
            if (index !== -1) {
                this.usersOnThisFloor.splice(index, 1);

                changed = true;
            }
        }

        if (changed) {
            this.rebindTooltip();
        }
    }

    _getLinkedDungeonFloorSwitchMarker(): DungeonFloorSwitchMarker | null {
        if (this.linked_dungeon_floor_switch_marker_id === null) {
            return null;
        }

        let dungeonFloorSwitchMarkerMapObjectGroup = this.map.mapObjectGroupManager.getDungeonFloorSwitchMarkerMapObjectGroup()!;

        return dungeonFloorSwitchMarkerMapObjectGroup.findMapObjectById(this.linked_dungeon_floor_switch_marker_id) as DungeonFloorSwitchMarker | null;
    }

    /**
     * The mapping editor always shows every marker on split floors, whatever the facade style is.
     */
    _isOnFacade(): boolean {
        let state = getState();

        return !(state.getMapContext() instanceof MapContextMappingVersionEdit) && state.isCurrentDungeonFacadeEnabled() as boolean;
    }

    /**
     * On the facade, a marker whose linked marker is hidden there is the only marker left for that transition,
     * so it points both ways.
     */
    _isOnlyMarkerOfTransitionOnFacade(): boolean {
        if (!this._isOnFacade()) {
            return false;
        }

        let linkedDungeonFloorSwitchMarker = this._getLinkedDungeonFloorSwitchMarker();

        return linkedDungeonFloorSwitchMarker !== null && linkedDungeonFloorSwitchMarker.hidden_in_facade;
    }

    _getMapIconTypeKey(): string | undefined {
        let direction = this.direction ?? this.floorCouplingDirection;

        if (this._isOnlyMarkerOfTransitionOnFacade()) {
            if (direction === 'left' || direction === 'right') {
                return 'door_left_right';
            } else if (direction === 'up' || direction === 'down') {
                return 'door_up_down';
            }
        }

        return ({
            'down': 'door_down',
            'left': 'door_left',
            'right': 'door_right',
            'up': 'door_up',
        } as Record<string, string>)[direction];
    }

    _refreshMapIconType(): void {
        this.setMapIconType(getState().getMapContext().getMapIconTypeByKey(this._getMapIconTypeKey() as string));
    }

    _getDecorator(): L.Layer | null {
        let result = null;

        if (getState().isCurrentDungeonFacadeEnabled()) {
            let linkedDungeonFloorSwitchMarker = this._getLinkedDungeonFloorSwitchMarker();

            if (linkedDungeonFloorSwitchMarker !== null && linkedDungeonFloorSwitchMarker.isVisible()) {
                result = this.visual.createConnectionLayer(
                    this.layer!.getLatLng(),
                    linkedDungeonFloorSwitchMarker.layer!.getLatLng(),
                    this.mouseOver
                );
            }
        }

        return result;
    }

    /**
     * @inheritDoc
     */
    _createVisual(map: DungeonMap): DungeonFloorSwitchMarkerVisual {
        return new DungeonFloorSwitchMarkerVisual(map, this);
    }

    /**
     * @inheritDoc
     */
    onLayerInit(): void {
        console.assert(this instanceof DungeonFloorSwitchMarker, 'this is not a DungeonFloorSwitchMarker', this);
        super.onLayerInit();

        this.visual.bindInteractions();
    }

    /**
     * Goes to the floor this marker leads to. Tol'dagor doors don't have a target (locked doors), and the facade
     * already shows every floor.
     */
    switchFloor(): void {
        let state = getState();
        if (!state.isCurrentDungeonFacadeEnabled() && this.target_floor_id !== null) {
            state.setFloorId(this.target_floor_id);
        }
    }

    setMouseOver(mouseOver: boolean): void {
        this.mouseOver = mouseOver;
        this._rebuildDecorator();
    }

    getTooltipOptions(): L.TooltipOptions {
        return {
            permanent: this.usersOnThisFloor.length > 0
        };
    }

    /**
     * Return the text that is displayed on the label of this Map Icon.
     */
    getDisplayText(): string {
        console.assert(this instanceof DungeonFloorSwitchMarker, 'this is not a DungeonFloorSwitchMarker', this);

        let state = getState();

        // We do not know the names of the other floors at this point - awkward
        if (state.isCurrentDungeonFacadeEnabled()) {
            return '';
        }

        if (this.usersOnThisFloor.length > 0) {
            let echo = state.getEchoHandler();
            let usernames: string[] = [];
            for (let i = 0; i < this.usersOnThisFloor.length; i++) {
                let echoUser = echo.getUserByPublicKey(this.usersOnThisFloor[i]);
                if (echoUser !== null) {
                    usernames.push(echoUser.getName());
                }
            }

            return usernames.join(', ');
        }

        let targetFloor = state.getMapContext().getFloorById(this.target_floor_id as number);

        if (targetFloor !== false) {
            // if (state.isCurrentDungeonFacadeEnabled()) {
            //     return lang.get('js.dungeonfloorswitchmarker_to_label', {floor: lang.get(targetFloor.name)});
            // } else {
            return lang.get('js.dungeonfloorswitchmarker_go_to_label', {floor: lang.get(targetFloor.name)});
            // }
        } else {
            return `${lang.get('js.dungeonfloorswitchmarker_unknown_label')}`;
        }
    }

    isEditable(): boolean {
        return super.isEditable() && getState().getMapContext() instanceof MapContextMappingVersionEdit;
    }

    toString(): string {
        return `Floor switcher (${this.comment === null ? '' : this.comment.substring(0, 25)})`;
    }

    shouldBeVisible(): boolean {
        if (this._isOnFacade() && this.hidden_in_facade) {
            return false;
        }

        return super.shouldBeVisible();
    }

    cleanup(): void {
        super.cleanup();
        getState().unregister(StateManager.SIGNALS.FLOORID_CHANGED, this);
        this.unregister(MapObject.SIGNALS.OBJECT_INITIALIZED, this);
        this.unregister(MapObject.SIGNALS.SHOWN, this, this._refreshVisualOnShown);

        if (getState().isEchoEnabled()) {
            getState().getEchoHandler().unregister(EchoHandler.SIGNALS.MOUSEPOSITION_RECEIVED, this);
        }
    }
}
