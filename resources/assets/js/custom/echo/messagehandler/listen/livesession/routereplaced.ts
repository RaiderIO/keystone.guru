import {LiveSessionRouteReplacedMessage} from '../../../message/listen/livesession/routereplaced.ts';
import {MessageHandler} from '../../messagehandler.ts';
import type {EchoPayload} from '../../../../../types/echo.d.ts';

/**
 * The live session's route had an upgrade draft applied onto it: every map object this page loaded is gone, so the
 * viewer is told to reload.
 */
export class RouteReplacedHandler extends MessageHandler {

    constructor(echo: EchoHandler) {
        super(echo, LiveSessionRouteReplacedMessage.getName());
    }

    onReceive(e: EchoPayload) {
        super.onReceive(e);

        showWarningNotification(lang.get('js.mapping_version_upgrade_route_replaced_label'), {timeout: false});
    }
}
