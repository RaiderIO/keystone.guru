// @ts-nocheck
class PlayerPosition extends MapObject {
    constructor(map, layer) {
        super(map, layer, {name: 'playerposition'});

        /** @type {PlayerPositionPlayer|null} */
        this.player = null;

        /** @type {PlayerPositionVisual} */
        this.visual = new PlayerPositionVisual(map, this);

        this.register(MapObject.SIGNALS.OBJECT_INITIALIZED, this, this._refreshVisual.bind(this));
        getState().register(StateManager.SIGNALS.MAPZOOMLEVEL_CHANGED, this, this._refreshVisual.bind(this));
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force) {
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
    _refreshVisual() {
        console.assert(this instanceof PlayerPosition, 'this is not a PlayerPosition', this);

        this.visual.refresh();
    }

    /**
     * @returns {L.Marker|null}
     */
    getVisualLayer() {
        return this.layer;
    }

    /**
     * @param {Number} lat
     * @param {Number} lng
     * @param {Number} floorId
     */
    setPosition(lat, lng, floorId) {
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
     *
     * @param {Number} lat
     * @param {Number} lng
     * @param {Number} floorId
     */
    moveTo(lat, lng, floorId) {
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
     *
     * @param {Number} lat
     * @param {Number} lng
     */
    setInterpolatedPosition(lat, lng) {
        console.assert(this instanceof PlayerPosition, 'this is not a PlayerPosition', this);

        this.lat = lat;
        this.lng = lng;

        this.visual.setLatLng(lat, lng);
    }

    /**
     * @param {Number|null} classId
     * @param {Number|null} specializationId
     * @param {String|null} specializationIconUrl
     */
    setClassSpecialization(classId, specializationId, specializationIconUrl) {
        console.assert(this instanceof PlayerPosition, 'this is not a PlayerPosition', this);

        this.class_id = classId ?? null;
        this.specialization_id = specializationId ?? null;
        this.specialization_icon_url = specializationIconUrl ?? null;

        this._refreshVisual();
    }

    isEditable() {
        return false;
    }

    isDeletable() {
        return false;
    }

    isEditableByPopup() {
        return false;
    }

    save() {
        // Not persisted
    }

    delete() {
        // Not persisted
    }

    cleanup() {
        super.cleanup();

        if (this.player !== null) {
            this.player.stop();
        }

        getState().unregister(StateManager.SIGNALS.MAPZOOMLEVEL_CHANGED, this);
        this.unregister(MapObject.SIGNALS.OBJECT_INITIALIZED, this);
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        PlayerPosition,
    });
}
