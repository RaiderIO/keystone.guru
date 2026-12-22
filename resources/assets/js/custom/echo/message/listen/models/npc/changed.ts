import {ModelMessage} from '../../../modelmessage.ts';
import type {EchoModel} from '../../../../../../types/echo.d.ts';

export class NpcChangedMessage extends ModelMessage {
    declare model: EchoModel;
    declare model_class: string;
    declare removed_from_dungeon: boolean;
    declare old_npc_id: number | null;

    static getName() {
        return 'npc-changed';
    }
}
