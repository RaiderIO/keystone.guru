/**
 * The live session's route had an upgrade draft applied onto it: every map object this page loaded is gone, so the
 * viewer is told to reload.
 */
class RouteReplacedHandler extends MessageHandler {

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

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        RouteReplacedHandler,
    });
}
