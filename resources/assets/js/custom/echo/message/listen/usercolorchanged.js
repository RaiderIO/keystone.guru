import {ModelMessage} from '../modelmessage.js';

/**
 * @property {String} model_class
 * @property {Object} model
 * @property {string} color
 */
export class UserColorChangedMessage extends ModelMessage {
    static getName() {
        return 'user-color-changed';
    }
}
