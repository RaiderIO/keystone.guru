// @ts-nocheck
let LeafletIconPlayerPositionUnknown = L.divIcon({
    html: '<i class="fas fa-icons"></i>',
    iconSize: [32, 32],
    className: 'map_icon marker_div_icon_font_awesome map_icon_div_icon_unknown user_mouse_position_unknown'
});

let LeafletIconPlayerPositionMarker = L.Marker.extend({
    options: {
        icon: LeafletIconPlayerPositionUnknown
    }
});

/**
 * What a {@see PlayerPositionVisual} asks of the player position it draws.
 *
 * @typedef {Object} PlayerPositionVisualOwner
 * @property {function(): L.Marker|null} getVisualLayer The marker the player is drawn on
 * @property {String|null} character_name
 * @property {String|null} specialization_icon_url
 */

/**
 * Draws a player's position in a live session: the marker with their initials or specialization icon, and where it
 * sits on the map.
 */
class PlayerPositionVisual {
    /**
     * @param {DungeonMap} map
     * @param {PlayerPositionVisualOwner} owner
     */
    constructor(map, owner) {
        /** @type {DungeonMap} */
        this.map = map;
        /** @type {PlayerPositionVisualOwner} */
        this.owner = owner;
    }

    /**
     * @returns {L.DivIcon} The marker for the current zoom level
     */
    createIcon() {
        let template = Handlebars.templates['map_player_position_visual_template'];

        let width = c.map.mapicon.calculateSize(32);
        let height = c.map.mapicon.calculateSize(32);
        // 4 for padding
        let textWidth = width - (4 + 18);
        textWidth += (c.map.leafletSettings.maxNativeZoom - getState().getMapZoomLevel());

        let characterName = this.owner.character_name ?? '';
        let initials = characterName.length > 0 ? characterName.substring(0, 2).toUpperCase() : '?';

        let handlebarsData = $.extend({}, {
            character_name: characterName,
            initials: initials,
            specialization_icon_url: this.owner.specialization_icon_url ?? null,
            width: width,
            height: height,
            textWidth: textWidth
        });

        return L.divIcon({
            html: template(handlebarsData),
            iconSize: [width, height],
            iconAnchor: [width / 2, height / 2],
            tooltipAnchor: [0, -(height / 2)],
            popupAnchor: [0, -(height / 2)],
            className: 'player_position'
        });
    }

    /**
     * Sets the marker for the current zoom level, if the player has one.
     */
    refresh() {
        let layer = this.owner.getVisualLayer();
        if (layer !== null) {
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
        PlayerPositionVisual,
        LeafletIconPlayerPositionUnknown,
    });
}
