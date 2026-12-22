import {Message} from '../../message.ts';

/**
 * @property {Object[]} invitees
 */
export class LiveSessionInviteMessage extends Message {
    static getName() {
        return 'livesession-invite';
    }
}
