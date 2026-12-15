import {Message} from '../../../message.js';

/**
 @property {Number} model_id
 @property {String} model_class
 */
export class NpcDeletedMessage extends Message {
    static getName() {
        return 'npc-deleted';
    }
}
