import {MessageFactory} from '../../message/messagefactory.ts';
import {MessageHandler} from '../messagehandler.ts';
import type {PresenceChannel} from 'pusher-js';
import type {EchoPresenceChannel, WhisperMetadata} from '../../../../types/echo.d.ts';

export class WhisperMessageHandler extends MessageHandler {
    static SIGNALS = Object.freeze({
        ...MessageHandler.SIGNALS,
        MESSAGE_SENT: 'message:sent',
    });

    declare presenceChannel: EchoPresenceChannel | null;

    constructor(echo: EchoHandler, message: string) {
        super(echo, message);

        this.presenceChannel = null;
    }

    setup(presenceChannel: EchoPresenceChannel) {
        this.presenceChannel = presenceChannel;
        this.presenceChannel.listenForWhisper(this.getMessage(), this._onWhisperReceived.bind(this));
    }

    /**
     * Sends an object across the whisper channel
     * @protected
     */
    send(message: Message) {
        // Prevent sending of private properties
        let obj = message.toObject();
        // Receivers take the sender from the presence member the websocket server attaches to the event
        delete obj.user;

        this.presenceChannel!.whisper(this.getMessage(), obj);
        this.signal(WhisperMessageHandler.SIGNALS.MESSAGE_SENT, obj);
    }

    /**
     * @param metadata Set by pusher-js; carries the sender's presence member id as user_id
     * @private
     */
    _onWhisperReceived(payload: Record<string, any>, metadata: WhisperMetadata | undefined) {
        let echoUser = this._getSender(metadata);
        if (echoUser === null) {
            return;
        }

        let message: Message | null = new MessageFactory().create(this.getMessage().substring(1), payload);
        if (message === null) {
            return;
        }

        message.user = {public_key: echoUser.getPublicKey()};
        echoUser.setFloorId(message.floor_id);

        this.signal(MessageHandler.SIGNALS.MESSAGE_RECEIVED, {message: message, echoUser: echoUser});
    }

    /**
     * @returns The connected user that sent the whisper, or null if they are not a member of the presence channel
     * @private
     */
    _getSender(metadata: WhisperMetadata | undefined): EchoUser | null {
        if (typeof metadata !== 'object' || metadata === null ||
            typeof metadata.user_id === 'undefined' || metadata.user_id === null) {
            return null;
        }

        let member = (this.presenceChannel!.subscription as PresenceChannel).members.get(metadata.user_id);
        if (member === null || typeof member.info !== 'object' || member.info === null ||
            typeof member.info.public_key !== 'string') {
            return null;
        }

        return this.echo.getUserByPublicKey(member.info.public_key);
    }
}
