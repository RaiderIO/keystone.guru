import {Message} from '../../message.ts';

export class LiveSessionInviteMessage extends Message {
    /** The public keys of the invited users. */
    declare invitees: string[];
    declare url: string;

    static getName() {
        return 'livesession-invite';
    }
}
