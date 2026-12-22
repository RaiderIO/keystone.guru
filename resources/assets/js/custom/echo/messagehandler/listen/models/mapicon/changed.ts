import {MapIconChangedMessage} from '../../../../message/listen/models/mapicon/changed.ts';
import {ModelChangedHandler} from '../modelchangedhandler.ts';

/** @typedef {import('../../../../../../types/echo.d.ts').ModelChangedPayload} ModelChangedPayload */

export class MapIconChangedHandler extends ModelChangedHandler {

    constructor(echo) {
        super(echo, MapIconChangedMessage.getName());
    }

    /**
     *
     * @param {ModelChangedPayload} e
     * @return boolean
     */
    onReceive(e) {
        let shouldHandle = super.onReceive(e);

        console.log(`MapIconChangedHandler::onReceive:`, shouldHandle, e);
        if (shouldHandle) {
            let mapIconMapObjectGroup = this.echo.map.mapObjectGroupManager.getMapIconMapObjectGroup();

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
