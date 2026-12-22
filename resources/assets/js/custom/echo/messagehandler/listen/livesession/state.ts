import {LiveSessionStateMessage} from '../../../message/listen/livesession/state.ts';
import {MessageHandler} from '../../messagehandler.ts';

/** @typedef {import('../../../../../types/echo.d.ts').LiveSessionStatePayload} LiveSessionStatePayload */

/**
 * Applies every live session state broadcast, including the ones this user's own actions caused: the state is the
 * server's, not an echo of a local change.
 */
export class LiveSessionStateHandler extends MessageHandler {

    constructor(echo) {
        super(echo, LiveSessionStateMessage.getName());
    }

    /**
     * @param {LiveSessionStatePayload} e
     */
    onReceive(e) {
        super.onReceive(e);

        let liveSessionStateManager = this.echo.map.liveSessionStateManager ?? null;
        if (liveSessionStateManager !== null) {
            liveSessionStateManager.setState(e.state);
        }
    }
}
