import {MessageFactory} from '../message/messagefactory.ts';
import {Signalable} from '../../signalable.ts';
import type {EchoPayload, EchoPresenceChannel} from '../../../types/echo.d.ts';

export class MessageHandler extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        MESSAGE_RECEIVED: 'message:received',
    });

    declare echo: EchoHandler;
    declare message: string;

    constructor(echo: EchoHandler, message: string) {
        super();

        this.echo = echo;
        // Ensure the message starts with a dot
        this.message = message[0] !== '.' ? `.${message}` : message;
    }

    getMessage(): string {
        return this.message;
    }

    setup(presenceChannel: EchoPresenceChannel) {
        console.assert(this instanceof MessageHandler, 'this is not a MessageHandler', this);

        console.log(`Listening for ${this.getMessage()}`);
        // console.log(presenceChannel);
        presenceChannel.listen(this.getMessage(), this.onReceive.bind(this));
    }

    onReceive(e: EchoPayload) {
        console.assert(this instanceof MessageHandler, 'this is not a MessageHandler', this);

        if(!(['mouse-position', 'viewport'].includes(e.__name))) {
            console.log(`MessageHandler::onReceive:`, e);
        }

        // Try to re-map the received message to an object that we know of
        let message = new MessageFactory().create(e.__name, e);

        if (message !== null) {
            let echoUser = this.echo.getUserByPublicKey(message.user.public_key);

            // Floor ID is always set - so set it here
            if (echoUser !== null) {
                echoUser.setFloorId(message.floor_id);
            }

            this.signal(MessageHandler.SIGNALS.MESSAGE_RECEIVED, {message: message});
        }
    }
}
