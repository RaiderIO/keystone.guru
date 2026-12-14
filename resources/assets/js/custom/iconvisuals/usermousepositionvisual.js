// @ts-nocheck
let LeafletIconUserMousePositionUnknown = L.divIcon({
    html: '<i class="fas fa-icons"></i>',
    iconSize: [32, 32],
    className: 'map_icon marker_div_icon_font_awesome map_icon_div_icon_unknown user_mouse_position_unknown'
});

let LeafletIconUserMousePositionMarker = L.Marker.extend({
    options: {
        icon: LeafletIconUserMousePositionUnknown
    }
});

/**
 * What a {@see UserMousePositionVisual} asks of the mouse position it draws.
 *
 * @typedef {Object} UserMousePositionVisualOwner
 * @property {function(): L.Marker|null} getVisualLayer The marker the cursor is drawn on
 * @property {function(): Boolean} isVisible
 * @property {String} public_key
 * @property {String} initials
 * @property {String} color
 * @property {String|null} avatar_url
 */

/**
 * Draws another user's cursor: the marker with their avatar or initials, and where it sits on the map.
 */
class UserMousePositionVisual {
    /**
     * @param {DungeonMap} map
     * @param {UserMousePositionVisualOwner} owner
     */
    constructor(map, owner) {
        /** @type {DungeonMap} */
        this.map = map;
        /** @type {UserMousePositionVisualOwner} */
        this.owner = owner;
    }

    /**
     * @returns {L.DivIcon} The marker for the current zoom level
     */
    createIcon() {
        let template = Handlebars.templates['map_user_mouse_position_visual_template'];

        let width = c.map.mapicon.calculateSize(32);
        let height = c.map.mapicon.calculateSize(32);
        // Two initials at this ratio of the marker stay inside the circle at every zoom level
        let fontSize = Math.floor(Math.min(width, height) * 0.4);

        let handlebarsData = $.extend({}, {
            public_key: this.owner.public_key,
            initials: this.owner.initials,
            color: this.owner.color,
            avatar_url: this.owner.avatar_url,
            width: width,
            height: height,
            fontSize: fontSize
        });

        return L.divIcon({
            html: template(handlebarsData),
            iconSize: [width, height],
            tooltipAnchor: [0, -(height / 2)],
            popupAnchor: [0, -(height / 2)],
            className: 'user_mouse_position'
        });
    }

    /**
     * Sets the marker for the current zoom level. Init once or only when visible (as in, only update icons on the
     * same floor).
     */
    refresh() {
        let layer = this.owner.getVisualLayer();
        if (this.owner.isVisible() || (layer !== null && layer.getIcon() === LeafletIconUserMousePositionUnknown)) {
            layer.setIcon(this.createIcon());
        }
    }

    /**
     * @param {Number} lat
     * @param {Number} lng
     */
    setLatLng(lat, lng) {
        this.owner.getVisualLayer().setLatLng(L.latLng(lat, lng));
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        UserMousePositionVisual,
        LeafletIconUserMousePositionUnknown,
    });
}
