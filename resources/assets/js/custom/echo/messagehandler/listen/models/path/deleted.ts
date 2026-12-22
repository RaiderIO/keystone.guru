import {ModelDeletedHandler} from '../modeldeletedhandler.ts';
import {PathDeletedMessage} from '../../../../message/listen/models/path/deleted.ts';
import type {ModelDeletedPayload} from '../../../../../../types/echo.d.ts';

export class PathDeletedHandler extends ModelDeletedHandler {

    constructor(echo: EchoHandler) {
        super(echo, PathDeletedMessage.getName());
    }

    onReceive(e: ModelDeletedPayload) {
        let shouldHandle = super.onReceive(e);

        console.log(`PathDeletedHandler::onReceive: ${e.model_id} ${e.model_class}`);

        if (shouldHandle) {
            let pathMapObjectGroup = this.echo.map.mapObjectGroupManager.getPathMapObjectGroup()!;

            let mapObject = pathMapObjectGroup.findMapObjectById(e.model_id);
            if (mapObject !== null) {
                mapObject.localDelete();
                this._showDeletedFromEcho(mapObject, e.user);
            }
        }

        return shouldHandle;
    }
}
