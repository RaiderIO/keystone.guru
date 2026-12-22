import {Message} from '../../../message.ts';

/**
 @property {Number} model_id
 @property {String} model_class
 */
export class ArrowDeletedMessage extends Message {
    static getName() {
        return 'arrow-deleted';
    }
}
