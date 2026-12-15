import {Message} from '../../../message.js';

/**
 @property {Number} model_id
 @property {String} model_class
 */
export class BrushlineDeletedMessage extends Message {
    static getName() {
        return 'brushline-deleted';
    }
}
