import {MapIconDeletedMessage} from '../../../../message/listen/models/mapicon/deleted.ts';
import {ModelDeletedHandler} from '../modeldeletedhandler.ts';
import type {ModelDeletedPayload} from '../../../../../../types/echo.d.ts';

export class MapIconDeletedHandler extends ModelDeletedHandler {

    constructor(echo: EchoHandler) {
        super(echo, MapIconDeletedMessage.getName());
    }

    onReceive(e: ModelDeletedPayload) {
        let shouldHandle = super.onReceive(e);

        console.log(`MapIconDeletedHandler::onReceive: ${e.model_id} ${e.model_class}`);

        if (shouldHandle) {

            let mapIconMapObjectGroup = this.echo.map.mapObjectGroupManager.getMapIconMapObjectGroup()!;

            let mapObject = mapIconMapObjectGroup.findMapObjectById(e.model_id);
            if (mapObject !== null) {
                mapObject.localDelete();
                this._showDeletedFromEcho(mapObject, e.user);
            }
        }

        return shouldHandle;
    }
}
