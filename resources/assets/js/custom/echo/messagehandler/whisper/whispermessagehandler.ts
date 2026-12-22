import {MessageFactory} from '../../message/messagefactory.ts';
import {MessageHandler} from '../messagehandler.ts';

/** @typedef {import('../../../../types/echo.d.ts').EchoPresenceChannel} EchoPresenceChannel */

export class WhisperMessageHandler extends MessageHandler {
    static SIGNALS = Object.freeze({
        ...MessageHandler.SIGNALS,
        MESSAGE_SENT: 'message:sent',
    });

    constructor(echo, message) {
        super(echo, message);

        /** @type {EchoPresenceChannel|null} */
        this.presenceChannel = null;
    }

    /**
     *
     * @param {EchoPresenceChannel} presenceChannel
     */
    setup(presenceChannel) {
        this.presenceChannel = presenceChannel;
        this.presenceChannel.listenForWhisper(this.getMessage(), this._onWhisperReceived.bind(this));
    }

    /**
     * Sends an object across the whisper channel
     * @param message Message
     * @protected
     */
    send(message) {
        // Prevent sending of private properties
        let obj = message.toObject();
        // Receivers take the sender from the presence member the websocket server attaches to the event
        delete obj.user;

        this.presenceChannel.whisper(this.getMessage(), obj);
        this.signal(WhisperMessageHandler.SIGNALS.MESSAGE_SENT, obj);
    }

    /**
     * @param {Object} payload
     * @param {Object|undefined} metadata Set by pusher-js; carries the sender's presence member id as user_id
     * @private
     */
    _onWhisperReceived(payload, metadata) {
        let echoUser = this._getSender(metadata);
        if (echoUser === null) {
            return;
        }

        /** @type {Message|null} */
        let message = new MessageFactory().create(this.getMessage().substring(1), payload);
        if (message === null) {
            return;
        }

        message.user = {public_key: echoUser.getPublicKey()};
        echoUser.setFloorId(message.floor_id);

        this.signal(MessageHandler.SIGNALS.MESSAGE_RECEIVED, {message: message, echoUser: echoUser});
    }

    /**
     * @param {Object|undefined} metadata
     * @returns {EchoUser|null} The connected user that sent the whisper, or null if they are not a member of the presence channel
     * @private
     */
    _getSender(metadata) {
        if (typeof metadata !== 'object' || metadata === null ||
            typeof metadata.user_id === 'undefined' || metadata.user_id === null) {
            return null;
        }

        let member = /** @type {import('pusher-js').PresenceChannel} */ (this.presenceChannel.subscription).members.get(metadata.user_id);
        if (member === null || typeof member.info !== 'object' || member.info === null ||
            typeof member.info.public_key !== 'string') {
            return null;
        }

        return this.echo.getUserByPublicKey(member.info.public_key);
    }
}
