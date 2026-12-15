import {Message} from '../../message.js';

/**
 * @property {Number} expires_in
 */
export class LiveSessionStopMessage extends Message {
    static getName() {
        return 'livesession-stop';
    }
}
