import {PolygonDeletedMessage} from '../../../../message/listen/models/polygon/deleted.ts';
import {ModelDeletedHandler} from '../modeldeletedhandler.ts';
import type {ModelDeletedPayload} from '../../../../../../types/echo.d.ts';

export class PolygonDeletedHandler extends ModelDeletedHandler {

    constructor(echo: EchoHandler) {
        super(echo, PolygonDeletedMessage.getName());
    }

    onReceive(e: ModelDeletedPayload) {
        let shouldHandle = super.onReceive(e);

        console.log(`PolygonDeletedHandler::onReceive: ${e.model_id} ${e.model_class}`);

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
