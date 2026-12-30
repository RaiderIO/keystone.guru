import {MAP_OBJECT_GROUP_MAP_TEXT, MAP_TEXT_PANE} from '../constants.ts';
import {trackMapTextScale} from '../models/maptextlabel.ts';
import {MapObjectGroup} from './mapobjectgroup.ts';
import type {MapTextPayload} from '../../types/map-payload.d.ts';

export class MapTextMapObjectGroup extends MapObjectGroup<MapText> {
    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, MAP_OBJECT_GROUP_MAP_TEXT, editable);

        this.fa_class = 'fa-font';
    }

    /**
     * @inheritDoc
     */
    _createLayerGroup(): L.LayerGroup {
        // The first layer group is made before there is a map; the group makes another one once there is
        let leafletMap = this.manager.map.leafletMap as L.Map | undefined;
        if (leafletMap && !leafletMap.getPane(MAP_TEXT_PANE)) {
            // Above the lines, below the enemies: they are on a canvas at 590 or among the markers at 600
            leafletMap.createPane(MAP_TEXT_PANE).style.zIndex = '585';
        }
        if (leafletMap) {
            trackMapTextScale(leafletMap);
        }

        return super._createLayerGroup();
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects(): MapTextPayload[] {
        return (getState().getMapContext() as MapContextDungeonRoute | MapContextDungeonRouteSearch).getMapTexts();
    }

    /**
     * @inheritDoc
     */
    _createLayer(remoteMapObject: Pick<MapTextPayload, 'lat' | 'lng'>): L.Marker {
        // Outside the editor a text must not swallow the clicks on what lies beneath it
        let isEditor = this.manager.map.options.edit;

        return L.marker([remoteMapObject.lat, remoteMapObject.lng], {
            interactive: isEditor,
            keyboard: isEditor,
            pane: MAP_TEXT_PANE,
        });
    }

    _createMapObject(layer: L.Marker | null, options: Record<string, any> = {}): MapText {
        console.assert(this instanceof MapTextMapObjectGroup, 'this is not a MapTextMapObjectGroup', this);

        return new MapText(this.manager.map, layer);
    }
}
