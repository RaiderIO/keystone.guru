import {Message} from '../../message.js';

export class LiveSessionRouteReplacedMessage extends Message {
    static getName() {
        return 'livesession-routereplaced';
    }
}
