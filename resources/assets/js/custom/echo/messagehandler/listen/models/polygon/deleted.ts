import {PolygonDeletedMessage} from '../../../../message/listen/models/polygon/deleted.ts';
import {ModelDeletedHandler} from '../modeldeletedhandler.ts';
import type {PolygonChangedHandler} from './changed.ts';
import type {ModelDeletedPayload} from '../../../../../../types/echo.d.ts';

export class PolygonDeletedHandler extends ModelDeletedHandler {

    declare _changedHandler: PolygonChangedHandler;

    constructor(echo: EchoHandler, changedHandler: PolygonChangedHandler) {
        super(echo, PolygonDeletedMessage.getName());

        this._changedHandler = changedHandler;
    }

    onReceive(e: ModelDeletedPayload) {
        let shouldHandle = super.onReceive(e);

        console.log(`PolygonDeletedHandler::onReceive: ${e.model_id} ${e.model_class}`);

        // Also for our own deletes: the coordinates of another user's change may still be on their way
        this._changedHandler.invalidateRequests(e.model_id);

        if (shouldHandle) {
            let polygonMapObjectGroup = this.echo.map.mapObjectGroupManager.getPolygonRouteMapObjectGroup()!;

            let mapObject = polygonMapObjectGroup.findMapObjectById(e.model_id);
            if (mapObject !== null) {
                mapObject.localDelete();
                this._showDeletedFromEcho(mapObject, e.user);
            }
        }

        return shouldHandle;
    }
}
