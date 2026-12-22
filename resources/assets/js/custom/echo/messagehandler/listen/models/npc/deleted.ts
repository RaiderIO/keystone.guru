import {MessageHandler} from '../../../messagehandler.ts';
import {NpcDeletedMessage} from '../../../../message/listen/models/npc/deleted.ts';
import type {ModelDeletedPayload} from '../../../../../../types/echo.d.ts';

export class NpcDeletedHandler extends MessageHandler {

    constructor(echo: EchoHandler) {
        super(echo, NpcDeletedMessage.getName());
    }


    onReceive(e: ModelDeletedPayload) {
        super.onReceive(e);
        let mapContext = getState().getMapContext() as MapContextMappingVersion;

        // Remove any existing NPC
        mapContext.removeRawNpcById(e.model_id);
    }
}
