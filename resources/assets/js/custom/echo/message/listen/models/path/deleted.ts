import {Message} from '../../../message.ts';

/**
 @property {Number} model_id
 @property {String} model_class
 */
export class PathDeletedMessage extends Message {
    static getName() {
        return 'path-deleted';
    }
}
