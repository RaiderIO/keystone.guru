import {MessageHandler} from '../../../messagehandler.ts';
import {NpcDeletedMessage} from '../../../../message/listen/models/npc/deleted.ts';

/** @typedef {import('../../../../../../types/echo.d.ts').ModelDeletedPayload} ModelDeletedPayload */

export class NpcDeletedHandler extends MessageHandler {

    constructor(echo) {
        super(echo, NpcDeletedMessage.getName());
    }


    /**
     * @param {ModelDeletedPayload} e
     */
    onReceive(e) {
        super.onReceive(e);
        let mapContext = /** @type {MapContextMappingVersion} */ (getState().getMapContext());

        // Remove any existing NPC
        mapContext.removeRawNpcById(e.model_id);
    }
}
