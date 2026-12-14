// @ts-nocheck
/**
 * getState() is not available in the global scope when this file loads, so the draw handler is built on demand.
 */
function initAwakenedObeliskGatewayIcon() {
    L.Draw.AwakenedObeliskGatewayMapIcon = L.Draw.Marker.extend({
        statics: {
            TYPE: MAP_OBJECT_GROUP_MAPICON_AWAKENED_OBELISK
        },
        options: {
            icon: getLeafletIcon(getState().getMapContext().getAwakenedObeliskGatewayMapIconType(), false)
        },
        initialize: function (map, options) {
            // Save the type so super can fire, need to do this as cannot do this.TYPE :(
            this.type = L.Draw.AwakenedObeliskGatewayMapIcon.TYPE;
            L.Draw.Feature.prototype.initialize.call(this, map, options);
        }
    });
}

class MapIconAwakenedObelisk extends MapIcon {
    constructor(map, layer) {
        super(map, layer);
    }

    /**
     * @inheritDoc
     */
    _createVisual(map) {
        return new MapIconAwakenedObeliskVisual(map, this);
    }

    _onObjectChanged() {
        super._onObjectChanged();

        if (!getState().isMapAdmin() && this.map.options.edit) {
            this.visual.bindGatewayClick();
        }
    }

    shouldBeVisible() {
        if (!getState().getMapContext().hasAffix(AFFIX_AWAKENED)) {
            return false;
        }

        return super.shouldBeVisible();
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        MapIconAwakenedObelisk,
    });
}
