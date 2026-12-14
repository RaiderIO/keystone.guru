// @ts-nocheck
let LeafletIconUnknown = L.divIcon({
    html: '<i class="fas fa-icons"></i>',
    iconSize: [32, 32],
    className: 'map_icon marker_div_icon_font_awesome map_icon_div_icon_unknown'
});

let LeafletIconUnknownEditMode = L.divIcon({
    html: '<i class="fas fa-icons"></i>',
    iconSize: [32, 32],
    className: 'map_icon marker_div_icon_font_awesome map_icon_div_icon_unknown leaflet-edit-marker-selected'
});

let LeafletIconUnknownDeleteMode = L.divIcon({
    html: '<i class="fas fa-icons"></i>',
    iconSize: [32, 32],
    className: 'map_icon marker_div_icon_font_awesome map_icon_div_icon_unknown leaflet-edit-marker-selected delete'
});

let LeafletIconMarker = L.Marker.extend({
    options: {
        icon: LeafletIconUnknown
    }
});


// let yellowDotCount = 0;
/**
 * Get the Leaflet Marker that represents said mapIconType
 * @param mapIconType null|obj When null, default unknown marker type is returned
 * @param editModeEnabled bool
 * @param deleteModeEnabled bool
 * @returns {*}
 */
function getLeafletIcon(mapIconType, editModeEnabled, deleteModeEnabled) {
    let icon;
    if (mapIconType === null) {
        console.warn('Unable to find mapIconType for null');
        icon = (editModeEnabled ? LeafletIconUnknownEditMode : (deleteModeEnabled ? LeafletIconUnknownDeleteMode : LeafletIconUnknown));
    } else {
        let template = Handlebars.templates['map_map_icon_visual_template'];

        let width = c.map.mapicon.calculateSize(mapIconType.width);
        let height = c.map.mapicon.calculateSize(mapIconType.height);

        let isSelectable = editModeEnabled || deleteModeEnabled;

        // let text = '';
        // if(mapIconType.key === MAP_ICON_TYPE_DOT_YELLOW) {
        //     text = ++yellowDotCount;
        // }

        let handlebarsData = $.extend({}, mapIconType, {
            selectedclass: (editModeEnabled ? ' leaflet-edit-marker-selected' : (deleteModeEnabled ? ' leaflet-edit-marker-selected delete' : '')),
            outer_width: width + (isSelectable ? 8 : 0),
            outer_height: height + (isSelectable ? 8 : 0),
            inner_width: width,
            inner_height: height,
            // text: text
        });

        icon = L.divIcon({
            html: template(handlebarsData),
            iconSize: [width, height],
            tooltipAnchor: [0, -(height / 2)],
            popupAnchor: [0, -(height / 2)],
            className: 'map_icon map_icon_' + mapIconType.key,
        });
    }
    return icon;
}

/**
 * What an {@see IconVisual} asks of the icon it draws.
 *
 * @typedef {Object} IconVisualOwner
 * @property {function(): L.Marker|null} getVisualLayer The marker the icon is drawn on
 * @property {function(): MapIconType} getVisualMapIconType The type that decides the icon's image and size
 * @property {function(): String|null} getVisualTooltipText See {@see Icon.getVisualTooltipText}
 * @property {function(): Object} getTooltipOptions Leaflet tooltip options on top of the default direction
 * @property {function(): Boolean} isVisible
 * @property {function(): Boolean} isEditable
 * @property {function(): Boolean} isDeletable
 * @property {function()} bindTooltip Rebinds the tooltip of the icon
 */

/**
 * Draws an icon: the marker image of its map icon type, highlighted while the icon can be edited or deleted, and its
 * tooltip.
 */
class IconVisual {
    /**
     * @param {DungeonMap} map
     * @param {IconVisualOwner} owner
     */
    constructor(map, owner) {
        /** @type {DungeonMap} */
        this.map = map;
        /** @type {IconVisualOwner} */
        this.owner = owner;
    }

    /**
     * Sets the marker image for the current map state, and rebinds the tooltip.
     */
    refresh() {
        let layer = this.owner.getVisualLayer();

        // Init once or only when visible (as in, only update icons on the same floor)
        if (this.owner.isVisible() || (layer !== null && layer.getIcon() === LeafletIconUnknown)) {
            let mapState = this.map.getMapState();
            layer.setIcon(
                getLeafletIcon(this.owner.getVisualMapIconType(),
                    (mapState instanceof EditMapState && this.owner.isEditable())
                    || (mapState instanceof MDTEnemySelection || mapState instanceof EnemyPatrolEnemySelection),
                    mapState instanceof DeleteMapState && this.owner.isDeletable()
                )
            );

            this.owner.bindTooltip();
        }
    }

    /**
     * Binds the tooltip text of the owner to its marker, wrapped when it is long.
     */
    bindTooltip() {
        let text = this.owner.getVisualTooltipText();
        if (text === null) {
            return;
        }

        text = c.map.sanitizeText(text);

        let layer = this.owner.getVisualLayer();

        // Wrap the text
        if (text.length > 75) {
            layer.bindTooltip(
                jQuery('<div/>', {
                    class: 'map_map_icon_comment_tooltip'
                }).html(text)[0].outerHTML, $.extend({
                    direction: 'top'
                }, this.owner.getTooltipOptions())
            );
        }
        // In case translation is empty (which happens with unknown icons for example)
        else if (text.length > 0) {
            layer.bindTooltip(text, $.extend({
                direction: 'top'
            }, this.owner.getTooltipOptions()));
        }
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        IconVisual,
        LeafletIconUnknown,
        LeafletIconUnknownEditMode,
        LeafletIconUnknownDeleteMode,
        getLeafletIcon,
    });
}
