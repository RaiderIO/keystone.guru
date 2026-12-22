import {Message} from '../../../message.ts';

export class NpcDeletedMessage extends Message {
    declare model_id: number;
    declare model_class: string;

    static getName() {
        return 'npc-deleted';
    }
}
