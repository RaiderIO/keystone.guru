import {MapIconChangedMessage} from '../../../../message/listen/models/mapicon/changed.ts';
import {ModelChangedHandler} from '../modelchangedhandler.ts';
import type {ModelChangedPayload} from '../../../../../../types/echo.d.ts';

export class MapIconChangedHandler extends ModelChangedHandler {

    constructor(echo: EchoHandler) {
        super(echo, MapIconChangedMessage.getName());
    }

    onReceive(e: ModelChangedPayload): boolean {
        let shouldHandle = super.onReceive(e);

        console.log(`MapIconChangedHandler::onReceive:`, shouldHandle, e);
        if (shouldHandle) {
            let mapIconMapObjectGroup = this.echo.map.mapObjectGroupManager.getMapIconMapObjectGroup()!;

            // Apply the correct coordinates for our choice of facade
            let coordinates = this._getCorrectLatLngFromEvent(e);
            if (coordinates !== false) {
                e.model = $.extend({}, e.model, coordinates);
            }

            let mapObject = mapIconMapObjectGroup.loadMapObject(e.model, null, e.user);
            mapIconMapObjectGroup.setMapObjectVisibility(mapObject, mapObject.shouldBeVisible());
        }

        return shouldHandle;
    }
}
