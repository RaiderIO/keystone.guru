import {LiveSessionRouteReplacedMessage} from '../../../message/listen/livesession/routereplaced.ts';
import {MessageHandler} from '../../messagehandler.ts';

/**
 * The live session's route had an upgrade draft applied onto it: every map object this page loaded is gone, so the
 * viewer is told to reload.
 */
export class RouteReplacedHandler extends MessageHandler {

    constructor(echo) {
        super(echo, LiveSessionRouteReplacedMessage.getName());
    }

    /**
     * @param {LiveSessionRouteReplacedMessage} e
     */
    onReceive(e) {
        super.onReceive(e);

        showWarningNotification(lang.get('js.mapping_version_upgrade_route_replaced_label'), {timeout: false});
    }
}
