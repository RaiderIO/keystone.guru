import {ArrowDeletedMessage} from '../../../../message/listen/models/arrow/deleted.ts';
import {ModelDeletedHandler} from '../modeldeletedhandler.ts';

/** @typedef {import('../../../../../../types/echo.d.ts').ModelDeletedPayload} ModelDeletedPayload */

export class ArrowDeletedHandler extends ModelDeletedHandler {

    constructor(echo) {
        super(echo, ArrowDeletedMessage.getName());
    }

    /**
     *
     * @param {ModelDeletedPayload} e
     */
    onReceive(e) {
        let shouldHandle = super.onReceive(e);

        console.log(`ArrowDeletedHandler::onReceive: ${e.model_id} ${e.model_class}`);

        if (shouldHandle) {
            let arrowMapObjectGroup = this.echo.map.mapObjectGroupManager.getArrowMapObjectGroup();

            let mapObject = arrowMapObjectGroup.findMapObjectById(e.model_id);
            if (mapObject !== null) {
                mapObject.localDelete();
                this._showDeletedFromEcho(mapObject, e.user);
            }
        }

        return shouldHandle;
    }
}
