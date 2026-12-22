import {Message} from '../../message.ts';

/**
 * @property {LiveSessionStateData} state
 */
export class LiveSessionStateMessage extends Message {
    static getName() {
        return 'livesession-state';
    }
}
