import {ModelDeletedHandler} from '../modeldeletedhandler.ts';
import {PathDeletedMessage} from '../../../../message/listen/models/path/deleted.ts';

/** @typedef {import('../../../../../../types/echo.d.ts').ModelDeletedPayload} ModelDeletedPayload */

export class PathDeletedHandler extends ModelDeletedHandler {

    constructor(echo) {
        super(echo, PathDeletedMessage.getName());
    }

    /**
     *
     * @param {ModelDeletedPayload} e
     */
    onReceive(e) {
        let shouldHandle = super.onReceive(e);

        console.log(`PathDeletedHandler::onReceive: ${e.model_id} ${e.model_class}`);

        if (shouldHandle) {
            let pathMapObjectGroup = this.echo.map.mapObjectGroupManager.getPathMapObjectGroup();

            let mapObject = pathMapObjectGroup.findMapObjectById(e.model_id);
            if (mapObject !== null) {
                mapObject.localDelete();
                this._showDeletedFromEcho(mapObject, e.user);
            }
        }

        return shouldHandle;
    }
}
