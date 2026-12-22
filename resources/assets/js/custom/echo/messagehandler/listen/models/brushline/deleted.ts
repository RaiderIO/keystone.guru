import {BrushlineDeletedMessage} from '../../../../message/listen/models/brushline/deleted.ts';
import {ModelDeletedHandler} from '../modeldeletedhandler.ts';

/** @typedef {import('../../../../../../types/echo.d.ts').ModelDeletedPayload} ModelDeletedPayload */

export class BrushlineDeletedHandler extends ModelDeletedHandler {

    constructor(echo) {
        super(echo, BrushlineDeletedMessage.getName());
    }

    /**
     *
     * @param {ModelDeletedPayload} e
     */
    onReceive(e) {
        let shouldHandle = super.onReceive(e);

        console.log(`BrushlineDeletedHandler::onReceive: ${e.model_id} ${e.model_class}`);

        if (shouldHandle) {
            let brushlineMapObjectGroup = this.echo.map.mapObjectGroupManager.getBrushlineMapObjectGroup();

            let mapObject = brushlineMapObjectGroup.findMapObjectById(e.model_id);
            if (mapObject !== null) {
                mapObject.localDelete();
                this._showDeletedFromEcho(mapObject, e.user);
            }
        }

        return shouldHandle;
    }
}
