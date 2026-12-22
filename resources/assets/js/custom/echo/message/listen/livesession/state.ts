import {Message} from '../../message.ts';
import type {LiveSessionStateData} from '../../../../mapcontext/livesessionstate.ts';

export class LiveSessionStateMessage extends Message {
    declare state: LiveSessionStateData;

    static getName() {
        return 'livesession-state';
    }
}
