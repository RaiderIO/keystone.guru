import {Message} from '../../message.ts';

export class LiveSessionRouteReplacedMessage extends Message {
    static getName() {
        return 'livesession-routereplaced';
    }
}
