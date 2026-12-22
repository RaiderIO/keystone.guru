import {Message} from '../../message.ts';

/**
 * @property {Number} expires_in
 */
export class LiveSessionStopMessage extends Message {
    static getName() {
        return 'livesession-stop';
    }
}
