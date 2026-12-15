import {Message} from '../../message.js';

/**
 * @property {LiveSessionStateData} state
 */
export class LiveSessionStateMessage extends Message {
    static getName() {
        return 'livesession-state';
    }
}
