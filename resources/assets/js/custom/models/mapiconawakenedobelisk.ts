import {AFFIX_AWAKENED, MAP_OBJECT_GROUP_MAPICON_AWAKENED_OBELISK} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.js';
import {getLeafletIcon} from '../iconvisuals/iconvisual.ts';
import {MapIconAwakenedObeliskVisual} from '../iconvisuals/mapiconawakenedobeliskvisual.ts';
import {MapIcon} from './mapicon.ts';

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
        initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: Record<string, any>) {
            // Save the type so super can fire, need to do this as cannot do this.TYPE :(
            this.type = L.Draw.AwakenedObeliskGatewayMapIcon.TYPE;
            L.Draw.Feature.prototype.initialize.call(this, map, options);
        }
    });
}

export class MapIconAwakenedObelisk extends MapIcon {
    declare visual: MapIconAwakenedObeliskVisual;

    constructor(map: DungeonMap, layer: L.Marker | null) {
        super(map, layer);
    }

    /**
     * @inheritDoc
     */
    _createVisual(map: DungeonMap): MapIconAwakenedObeliskVisual {
        return new MapIconAwakenedObeliskVisual(map, this);
    }

    _onObjectChanged(): void {
        super._onObjectChanged();

        if (!getState().isMapAdmin() && this.map.options.edit) {
            this.visual.bindGatewayClick();
        }
    }

    shouldBeVisible(): boolean {
        if (!getState().getMapContext().hasAffix(AFFIX_AWAKENED)) {
            return false;
        }

        return super.shouldBeVisible();
    }
}
