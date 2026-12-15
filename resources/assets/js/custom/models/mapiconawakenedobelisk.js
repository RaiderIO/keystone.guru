// @ts-nocheck
import {AFFIX_AWAKENED, MAP_OBJECT_GROUP_MAPICON_AWAKENED_OBELISK} from '../constants.js';
import {getLeafletIcon} from '../iconvisuals/iconvisual.js';
import {MapIconAwakenedObeliskVisual} from '../iconvisuals/mapiconawakenedobeliskvisual.js';
import {MapIcon} from './mapicon.js';

/**
 * getState() is not available in the global scope when this file loads, so the draw handler is built on demand.
 */
export function initAwakenedObeliskGatewayIcon() {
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

export class MapIconAwakenedObelisk extends MapIcon {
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
