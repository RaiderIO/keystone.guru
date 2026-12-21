import {LiveSessionStopMessage} from '../../../message/listen/livesession/stop.js';
import {MessageHandler} from '../../messagehandler.js';

/** @typedef {import('../../../../../types/echo.d.ts').LiveSessionStopPayload} LiveSessionStopPayload */

export class StopHandler extends MessageHandler {

    constructor(echo) {
        super(echo, LiveSessionStopMessage.getName());
    }


    /**
     *
     * @param {LiveSessionStopPayload} e
     */
    onReceive(e) {
        super.onReceive(e);

        // Make sure that we set the seconds in which it expires - otherwise it spawns at 0
        /** @type {MapContextLiveSession} */ (getState().getMapContext()).setExpiresInSeconds(e.expires_in);

        let code = /** @type {DungeonRouteLiveSession} */ (_inlineManager.getInlineCode('dungeonroute/livesession'));
        code.startExpiresCountdown();

        // Pop up the modal so that everyone knows it's stopped
        bootstrap.Modal.getOrCreateInstance(document.getElementById('stop_live_session_modal')).show();
    }
}
