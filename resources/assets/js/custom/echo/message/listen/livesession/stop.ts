import {Message} from '../../message.ts';

export class LiveSessionStopMessage extends Message {
    declare expires_in: number;

    static getName() {
        return 'livesession-stop';
    }
}
