import {LiveSessionStateMessage} from '../../../message/listen/livesession/state.ts';
import {MessageHandler} from '../../messagehandler.ts';
import type {LiveSessionStatePayload} from '../../../../../types/echo.d.ts';

/**
 * Applies every live session state broadcast, including the ones this user's own actions caused: the state is the
 * server's, not an echo of a local change.
 */
export class LiveSessionStateHandler extends MessageHandler {

    constructor(echo: EchoHandler) {
        super(echo, LiveSessionStateMessage.getName());
    }

    onReceive(e: LiveSessionStatePayload) {
        super.onReceive(e);

        let liveSessionStateManager = this.echo.map.liveSessionStateManager ?? null;
        if (liveSessionStateManager !== null) {
            liveSessionStateManager.setState(e.state);
        }
    }
}
