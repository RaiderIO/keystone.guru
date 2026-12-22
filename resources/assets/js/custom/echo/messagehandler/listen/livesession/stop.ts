import {LiveSessionStopMessage} from '../../../message/listen/livesession/stop.ts';
import {MessageHandler} from '../../messagehandler.ts';
import type {LiveSessionStopPayload} from '../../../../../types/echo.d.ts';

export class StopHandler extends MessageHandler {

    constructor(echo: EchoHandler) {
        super(echo, LiveSessionStopMessage.getName());
    }


    onReceive(e: LiveSessionStopPayload) {
        super.onReceive(e);

        // Make sure that we set the seconds in which it expires - otherwise it spawns at 0
        (getState().getMapContext() as MapContextLiveSession).setExpiresInSeconds(e.expires_in);

        let code = _inlineManager.getInlineCode('dungeonroute/livesession') as DungeonRouteLiveSession;
        code.startExpiresCountdown();

        // Pop up the modal so that everyone knows it's stopped
        bootstrap.Modal.getOrCreateInstance(document.getElementById('stop_live_session_modal')).show();
    }
}
