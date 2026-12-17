import {MapIconDeletedMessage} from '../../../../message/listen/models/mapicon/deleted.js';
import {ModelDeletedHandler} from '../modeldeletedhandler.js';

/** @typedef {import('../../../../../../types/echo.d.ts').ModelDeletedPayload} ModelDeletedPayload */

export class MapIconDeletedHandler extends ModelDeletedHandler {

    constructor(echo) {
        super(echo, MapIconDeletedMessage.getName());
    }

    /**
     *
     * @param {ModelDeletedPayload} e
     */
    onReceive(e) {
        let shouldHandle = super.onReceive(e);

        console.log(`MapIconDeletedHandler::onReceive: ${e.model_id} ${e.model_class}`);

        if (shouldHandle) {

            let mapIconMapObjectGroup = this.echo.map.mapObjectGroupManager.getMapIconMapObjectGroup();

            let mapObject = mapIconMapObjectGroup.findMapObjectById(e.model_id);
            if (mapObject !== null) {
                mapObject.localDelete();
                this._showDeletedFromEcho(mapObject, e.user);
            }
        }

        return shouldHandle;
    }
}
