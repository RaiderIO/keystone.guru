import {Message} from '../../../message.js';

/**
 @property {Number} model_id
 @property {String} model_class
 */
export class MapIconDeletedMessage extends Message {
    static getName() {
        return 'mapicon-deleted';
    }
}
