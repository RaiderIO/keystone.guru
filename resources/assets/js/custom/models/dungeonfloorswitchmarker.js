// @ts-nocheck
import {EchoHandler} from '../echo/echohandler.js';
import {DungeonFloorSwitchMarkerVisual, LeafletDungeonFloorSwitchIcon} from '../iconvisuals/dungeonfloorswitchmarkervisual.js';
import {MapContextMappingVersionEdit} from '../mapcontext/mapcontextmappingversionedit.js';
import {StateManager} from '../statemanager.js';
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
    initialize: function (map, options) {
        // Save the type so super can fire, need to do this as cannot do this.TYPE :(
        this.type = L.Draw.DungeonFloorSwitchMarker.TYPE;

        L.Draw.Feature.prototype.initialize.call(this, map, options);
    }
});

/**
 * @property {Number|null} source_floor_id
 * @property {Number} target_floor_id
 * @property {Number|null} linked_dungeon_floor_switch_marker_id
 * @property {String} floorCouplingDirection
 * @property {String|null} direction
 * @property {Boolean} hidden_in_facade
 */
export class DungeonFloorSwitchMarker extends Icon {

    constructor(map, layer) {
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
    _onFloorIdChanged(floorIdChangedEvent) {
        super._onFloorIdChanged(floorIdChangedEvent);

        // Invalidate the cache
        this._cachedAttributes = null;
        // Rebuild the popup so that we have proper
        this._assignPopup();
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force = false) {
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
                setter: function (value) {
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

    /**
     *
     * @param e
     * @private
     */
    _mousePositionReceived(e) {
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

    /**
     * @returns {DungeonFloorSwitchMarker|null}
     * @private
     */
    _getLinkedDungeonFloorSwitchMarker() {
        if (this.linked_dungeon_floor_switch_marker_id === null) {
            return null;
        }

        /** @type {DungeonFloorSwitchMarkerMapObjectGroup} */
        let dungeonFloorSwitchMarkerMapObjectGroup = this.map.mapObjectGroupManager.getDungeonFloorSwitchMarkerMapObjectGroup();

        return dungeonFloorSwitchMarkerMapObjectGroup.findMapObjectById(this.linked_dungeon_floor_switch_marker_id);
    }

    /**
     * The mapping editor always shows every marker on split floors, whatever the facade style is.
     * @returns {boolean}
     * @private
     */
    _isOnFacade() {
        let state = getState();

        return !(state.getMapContext() instanceof MapContextMappingVersionEdit) && state.isCurrentDungeonFacadeEnabled();
    }

    /**
     * On the facade, a marker whose linked marker is hidden there is the only marker left for that transition,
     * so it points both ways.
     * @returns {boolean}
     * @private
     */
    _isOnlyMarkerOfTransitionOnFacade() {
        if (!this._isOnFacade()) {
            return false;
        }

        let linkedDungeonFloorSwitchMarker = this._getLinkedDungeonFloorSwitchMarker();

        return linkedDungeonFloorSwitchMarker !== null && linkedDungeonFloorSwitchMarker.hidden_in_facade;
    }

    /**
     * @returns {String|undefined}
     * @private
     */
    _getMapIconTypeKey() {
        let direction = this.direction ?? this.floorCouplingDirection;

        if (this._isOnlyMarkerOfTransitionOnFacade()) {
            if (direction === 'left' || direction === 'right') {
                return 'door_left_right';
            } else if (direction === 'up' || direction === 'down') {
                return 'door_up_down';
            }
        }

        return {
            'down': 'door_down',
            'left': 'door_left',
            'right': 'door_right',
            'up': 'door_up',
        }[direction];
    }

    /**
     * @private
     */
    _refreshMapIconType() {
        this.setMapIconType(getState().getMapContext().getMapIconTypeByKey(this._getMapIconTypeKey()));
    }

    _getDecorator() {
        let result = null;

        if (getState().isCurrentDungeonFacadeEnabled()) {
            let linkedDungeonFloorSwitchMarker = this._getLinkedDungeonFloorSwitchMarker();

            if (linkedDungeonFloorSwitchMarker !== null && linkedDungeonFloorSwitchMarker.isVisible()) {
                result = this.visual.createConnectionLayer(
                    this.layer.getLatLng(),
                    linkedDungeonFloorSwitchMarker.layer.getLatLng(),
                    this.mouseOver
                );
            }
        }

        return result;
    }

    /**
     * @inheritDoc
     */
    _createVisual(map) {
        return new DungeonFloorSwitchMarkerVisual(map, this);
    }

    /**
     * @inheritDoc
     */
    onLayerInit() {
        console.assert(this instanceof DungeonFloorSwitchMarker, 'this is not a DungeonFloorSwitchMarker', this);
        super.onLayerInit();

        this.visual.bindInteractions();
    }

    /**
     * Goes to the floor this marker leads to. Tol'dagor doors don't have a target (locked doors), and the facade
     * already shows every floor.
     */
    switchFloor() {
        let state = getState();
        if (!state.isCurrentDungeonFacadeEnabled() && this.target_floor_id !== null) {
            state.setFloorId(this.target_floor_id);
        }
    }

    /**
     * @param {Boolean} mouseOver
     */
    setMouseOver(mouseOver) {
        this.mouseOver = mouseOver;
        this._rebuildDecorator();
    }

    /**
     *
     * @returns {{}}
     */
    getTooltipOptions() {
        return {
            permanent: this.usersOnThisFloor.length > 0
        };
    }

    /**
     * Return the text that is displayed on the label of this Map Icon.
     * @returns {string}
     */
    getDisplayText() {
        console.assert(this instanceof DungeonFloorSwitchMarker, 'this is not a DungeonFloorSwitchMarker', this);

        let state = getState();

        // We do not know the names of the other floors at this point - awkward
        if (state.isCurrentDungeonFacadeEnabled()) {
            return '';
        }

        if (this.usersOnThisFloor.length > 0) {
            let echo = state.getEchoHandler();
            let usernames = [];
            for (let i = 0; i < this.usersOnThisFloor.length; i++) {
                let echoUser = echo.getUserByPublicKey(this.usersOnThisFloor[i]);
                if (echoUser !== null) {
                    usernames.push(echoUser.getName());
                }
            }

            return usernames.join(', ');
        }

        let targetFloor = state.getMapContext().getFloorById(this.target_floor_id);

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

    isEditable() {
        return super.isEditable() && getState().getMapContext() instanceof MapContextMappingVersionEdit;
    }

    toString() {
        return `Floor switcher (${this.comment === null ? '' : this.comment.substring(0, 25)})`;
    }

    shouldBeVisible() {
        if (this._isOnFacade() && this.hidden_in_facade) {
            return false;
        }

        return super.shouldBeVisible();
    }

    cleanup() {
        super.cleanup();
        getState().unregister(StateManager.SIGNALS.FLOORID_CHANGED, this);
        this.unregister(MapObject.SIGNALS.OBJECT_INITIALIZED, this);
        this.unregister(MapObject.SIGNALS.SHOWN, this, this._refreshVisualOnShown);

        if (getState().isEchoEnabled()) {
            getState().getEchoHandler().unregister(EchoHandler.SIGNALS.MOUSEPOSITION_RECEIVED, this);
        }
    }
}
