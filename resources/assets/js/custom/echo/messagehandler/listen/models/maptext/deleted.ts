import {MapTextDeletedMessage} from '../../../../message/listen/models/maptext/deleted.ts';
import {ModelDeletedHandler} from '../modeldeletedhandler.ts';
import type {MapTextChangedHandler} from './changed.ts';
import type {ModelDeletedPayload} from '../../../../../../types/echo.d.ts';

export class MapTextDeletedHandler extends ModelDeletedHandler {

    declare _changedHandler: MapTextChangedHandler;

    constructor(echo: EchoHandler, changedHandler: MapTextChangedHandler) {
        super(echo, MapTextDeletedMessage.getName());

        this._changedHandler = changedHandler;
    }

    onReceive(e: ModelDeletedPayload) {
        let shouldHandle = super.onReceive(e);

        console.log(`MapTextDeletedHandler::onReceive: ${e.model_id} ${e.model_class}`);

        // Also for our own deletes: the text of another user's change may still be on their way
        this._changedHandler.invalidateRequests(e.model_id);

        if (shouldHandle) {
            let mapTextMapObjectGroup = this.echo.map.mapObjectGroupManager.getMapTextMapObjectGroup()!;

            let mapObject = mapTextMapObjectGroup.findMapObjectById(e.model_id);
            if (mapObject !== null) {
                mapObject.localDelete();
                this._showDeletedFromEcho(mapObject, e.user);
            }
        }

        return shouldHandle;
    }
}
