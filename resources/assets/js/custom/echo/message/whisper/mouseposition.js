import {Message} from '../message.js';

/**
 * @property {Object[]} points
 */
export class MousePositionMessage extends Message {
    static getName() {
        return 'mouse-position';
    }
}
