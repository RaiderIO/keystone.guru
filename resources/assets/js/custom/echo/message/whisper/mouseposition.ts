import {Message} from '../message.ts';

/**
 * @property {Object[]} points
 */
export class MousePositionMessage extends Message {
    static getName() {
        return 'mouse-position';
    }
}
