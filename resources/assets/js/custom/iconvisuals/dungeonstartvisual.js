// @ts-nocheck
const DUNGEON_START_ICON_SIZE = 24;

let LeafletDungeonStartIcon = new L.divIcon({
    iconSize: [DUNGEON_START_ICON_SIZE, DUNGEON_START_ICON_SIZE],
    className: 'dungeon_start_icon',
});

let LeafletDungeonStartMarker = L.Marker.extend({
    options: {
        icon: LeafletDungeonStartIcon,
    },
});

/**
 * What a {@see DungeonStartVisual} asks of the start it draws.
 *
 * @typedef {Object} DungeonStartVisualOwner
 * @property {function(): L.Marker|null} getVisualLayer The marker the start is drawn on
 * @property {function(): String} getVisualIconKey The map icon image the start shows
 * @property {function(): Boolean} isEditable
 * @property {function(): Boolean} isDeletable
 * @property {function()} bindTooltip Rebinds the tooltip of the start
 * @property {function()} navigate Called when the start is clicked
 */

/**
 * Draws a dungeon start: its icon, highlighted while it can be edited or deleted, its tooltip, and the click on it.
 */
class DungeonStartVisual {
    /**
     * @param {DungeonMap} map
     * @param {DungeonStartVisualOwner} owner
     */
    constructor(map, owner) {
        /** @type {DungeonMap} */
        this.map = map;
        /** @type {DungeonStartVisualOwner} */
        this.owner = owner;
    }

    /**
     * @returns {L.DivIcon} The icon for the current map state
     */
    createIcon() {
        let mapState = this.map.getMapState();
        let editModeEnabled = mapState instanceof EditMapState && this.owner.isEditable();
        let deleteModeEnabled = mapState instanceof DeleteMapState && this.owner.isDeletable();
        let selectableMargin = editModeEnabled || deleteModeEnabled ? 8 : 0;

        let size = c.map.mapicon.calculateSize(DUNGEON_START_ICON_SIZE);

        let template = Handlebars.templates['map_map_icon_visual_template'];
        let key = this.owner.getVisualIconKey();

        return L.divIcon({
            html: template({
                key: key,
                icon_url: `${this.map.options.assetsBaseUrl}/images/mapicon/${key}.png`,
                selectedclass: editModeEnabled ? ' leaflet-edit-marker-selected' : (deleteModeEnabled ? ' leaflet-edit-marker-selected delete' : ''),
                outer_width: size + selectableMargin,
                outer_height: size + selectableMargin,
                inner_width: size,
                inner_height: size,
            }),
            iconSize: [size, size],
            tooltipAnchor: [0, -(size / 2)],
            popupAnchor: [0, -(size / 2)],
            className: 'map_icon map_icon_dungeon_start',
        });
    }

    /**
     * Sets the icon for the current map state, and rebinds the tooltip.
     */
    refresh() {
        let layer = this.owner.getVisualLayer();
        if (layer === null) {
            return;
        }

        layer.setIcon(this.createIcon());
        this.owner.bindTooltip();
    }

    /**
     * @param {String} text
     */
    bindTooltip(text) {
        this.owner.getVisualLayer().bindTooltip(c.map.sanitizeText(text), {direction: 'top'});
    }

    /**
     * Hands clicks on the start to the owner.
     */
    bindInteractions() {
        this.owner.getVisualLayer().on('click', () => {
            this.owner.navigate();
        });
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        DungeonStartVisual,
        DUNGEON_START_ICON_SIZE,
        LeafletDungeonStartIcon,
    });
}
