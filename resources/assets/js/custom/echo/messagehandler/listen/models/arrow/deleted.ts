import {ArrowDeletedMessage} from '../../../../message/listen/models/arrow/deleted.ts';
import {ModelDeletedHandler} from '../modeldeletedhandler.ts';
import type {ModelDeletedPayload} from '../../../../../../types/echo.d.ts';

export class ArrowDeletedHandler extends ModelDeletedHandler {

    constructor(echo: EchoHandler) {
        super(echo, ArrowDeletedMessage.getName());
    }

    onReceive(e: ModelDeletedPayload) {
        let shouldHandle = super.onReceive(e);

        console.log(`ArrowDeletedHandler::onReceive: ${e.model_id} ${e.model_class}`);

        if (shouldHandle) {
            let arrowMapObjectGroup = this.echo.map.mapObjectGroupManager.getArrowMapObjectGroup()!;

            let mapObject = arrowMapObjectGroup.findMapObjectById(e.model_id);
            if (mapObject !== null) {
                mapObject.localDelete();
                this._showDeletedFromEcho(mapObject, e.user);
            }
        }

        return shouldHandle;
    }
}
