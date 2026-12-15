import {Message} from '../../message.js';

/**
 * @property {Object[]} invitees
 */
export class LiveSessionInviteMessage extends Message {
    static getName() {
        return 'livesession-invite';
    }
}
