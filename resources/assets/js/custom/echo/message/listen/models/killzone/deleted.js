import {Message} from '../../../message.js';

/**
 @property {Number} model_id
 @property {String} model_class
 */
export class KillZoneDeletedMessage extends Message {
    static getName() {
        return 'killzone-deleted';
    }
}
