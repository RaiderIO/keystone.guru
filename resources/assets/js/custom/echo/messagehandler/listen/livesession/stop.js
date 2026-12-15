// @ts-nocheck
import {LiveSessionStopMessage} from '../../../message/listen/livesession/stop.js';
import {MessageHandler} from '../../messagehandler.js';

export class StopHandler extends MessageHandler {

    constructor(echo) {
        super(echo, LiveSessionStopMessage.getName());
    }


    /**
     *
     * @param {LiveSessionStopMessage} e
     */
    onReceive(e) {
        super.onReceive(e);

        // Make sure that we set the seconds in which it expires - otherwise it spawns at 0
        getState().getMapContext().setExpiresInSeconds(e.expires_in);

        /** @type {DungeonRouteLiveSession} */
        let code = _inlineManager.getInlineCode('dungeonroute/livesession');
        code.startExpiresCountdown();

        // Pop up the modal so that everyone knows it's stopped
        bootstrap.Modal.getOrCreateInstance(document.getElementById('stop_live_session_modal')).show();
    }
}
